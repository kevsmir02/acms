<?php

namespace App\Actions\MigrationRehearsal;

use App\Enums\MigrationRehearsalStatus;
use App\Models\LegacyImportBatch;
use App\Models\MigrationRehearsalRun;
use App\Models\MigrationSourceFreeze;
use App\Models\User;
use App\Support\Database\DatabaseTargetGuard;
use App\Support\MigrationRehearsal\MigrationRehearsalGuardException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class FreezeMigrationSource
{
    public function __construct(
        private readonly DatabaseTargetGuard $databaseTargetGuard,
    ) {}

    public function execute(
        bool $syntheticFlag,
        int $rehearsalRunId,
        ?string $operatorIdentifier,
        ?string $authorizationReference,
        ?string $connection = null,
    ): MigrationSourceFreeze {
        if (! $syntheticFlag) {
            throw new MigrationRehearsalGuardException(
                'Source freeze refused: restricted to isolated synthetic rehearsals and requires --synthetic.',
            );
        }

        $connectionName = $this->databaseTargetGuard->assertSafeForSyntheticLegacyStaging(
            connection: $connection,
            exceptionClass: MigrationRehearsalGuardException::class,
        );

        $authRef = $authorizationReference !== null ? trim($authorizationReference) : '';

        if ($authRef === '' || strlen($authRef) > 128) {
            throw new MigrationRehearsalGuardException(
                'Source freeze refused: a non-blank --authorization-ref (up to 128 characters) is required.',
            );
        }

        $operator = $this->resolveOperator($connectionName, $operatorIdentifier);

        if (! Gate::forUser($operator)->allows('freezeSource', MigrationRehearsalRun::class)) {
            throw new MigrationRehearsalGuardException(
                sprintf('Source freeze refused: operator "%s" lacks activated migration freeze authority.', $operator->email),
            );
        }

        $run = MigrationRehearsalRun::on($connectionName)->find($rehearsalRunId);

        if (! $run instanceof MigrationRehearsalRun) {
            throw new MigrationRehearsalGuardException(
                sprintf('Source freeze refused: rehearsal run #%d does not exist.', $rehearsalRunId),
            );
        }

        if ($run->status !== MigrationRehearsalStatus::Completed || $run->batch_id === null) {
            throw new MigrationRehearsalGuardException(
                sprintf('Source freeze refused: rehearsal run #%d must be completed with a staged batch before freezing source.', $run->id),
            );
        }

        $batch = LegacyImportBatch::on($connectionName)->find($run->batch_id);

        if (! $batch instanceof LegacyImportBatch) {
            throw new MigrationRehearsalGuardException(
                sprintf('Source freeze refused: batch #%d linked to rehearsal #%d does not exist.', $run->batch_id, $run->id),
            );
        }

        $freezeDigest = strtolower(hash('sha256', json_encode([
            'dataset_id' => $run->dataset_id,
            'batch_id' => $batch->id,
            'source_manifest_sha256' => $run->source_manifest_sha256,
            'media_manifest_sha256' => $run->media_manifest_sha256,
            'historical_cogs_manifest_sha256' => $run->historical_cogs_manifest_sha256,
            'election_archive_manifest_sha256' => $run->election_archive_manifest_sha256,
        ], JSON_THROW_ON_ERROR)));

        $now = CarbonImmutable::now('UTC');

        return DB::connection($connectionName)->transaction(function () use (
            $connectionName,
            $run,
            $batch,
            $operator,
            $authRef,
            $freezeDigest,
            $now,
        ): MigrationSourceFreeze {
            $lockKey = 'acms:migration_source_freeze:'.$run->dataset_id;
            DB::connection($connectionName)->selectOne('SELECT pg_advisory_xact_lock(hashtext(?))', [$lockKey]);

            $existing = MigrationSourceFreeze::on($connectionName)
                ->where('dataset_id', $run->dataset_id)
                ->lockForUpdate()
                ->first();

            if ($existing instanceof MigrationSourceFreeze) {
                if (! hash_equals($existing->frozen_source_sha256, $run->source_manifest_sha256)) {
                    throw new MigrationRehearsalGuardException(
                        sprintf('Source freeze refused: dataset "%s" is already frozen at SHA-256 %s.', $run->dataset_id, $existing->frozen_source_sha256),
                    );
                }

                return $existing;
            }

            $freeze = new MigrationSourceFreeze([
                'dataset_id' => $run->dataset_id,
                'rehearsal_run_id' => $run->id,
                'frozen_batch_id' => $batch->id,
                'frozen_source_sha256' => $run->source_manifest_sha256,
                'freeze_digest_sha256' => $freezeDigest,
                'authorization_reference' => $authRef,
                'frozen_by_user_id' => $operator->id,
                'frozen_at' => $now,
                'final_delta_applied' => false,
                'final_delta_batch_id' => null,
                'final_delta_manifest_sha256' => null,
                'final_delta_applied_by_user_id' => null,
                'final_delta_applied_at' => null,
                'is_synthetic' => true,
            ]);
            $freeze->setConnection($connectionName);
            $freeze->save();

            $run->setConnection($connectionName);
            $run->update([
                'source_frozen_at' => $now,
                'source_freeze_digest_sha256' => $freezeDigest,
                'source_frozen_by_user_id' => $operator->id,
            ]);

            return $freeze;
        });
    }

    private function resolveOperator(string $connectionName, ?string $identifier): User
    {
        $normalized = $identifier !== null ? trim($identifier) : '';

        if ($normalized === '') {
            throw new MigrationRehearsalGuardException(
                'Source freeze refused: an authorized --operator email or user ID is required.',
            );
        }

        $operator = ctype_digit($normalized)
            ? User::on($connectionName)->find((int) $normalized)
            : User::on($connectionName)->whereRaw('LOWER(email) = ?', [strtolower($normalized)])->first();

        if (! $operator instanceof User) {
            throw new MigrationRehearsalGuardException(
                sprintf('Source freeze refused: operator "%s" was not found.', $normalized),
            );
        }

        return $operator;
    }
}
