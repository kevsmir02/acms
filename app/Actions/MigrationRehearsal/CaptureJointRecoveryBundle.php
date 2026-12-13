<?php

namespace App\Actions\MigrationRehearsal;

use App\Enums\MigrationRehearsalStatus;
use App\Enums\RecoveryRehearsalStatus;
use App\Models\MigrationRecoveryRehearsal;
use App\Models\MigrationRehearsalRun;
use App\Models\User;
use App\Support\Database\DatabaseTargetGuard;
use App\Support\MigrationRehearsal\JointRecoveryBundleService;
use App\Support\MigrationRehearsal\MigrationRehearsalGuardException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class CaptureJointRecoveryBundle
{
    public function __construct(
        private readonly DatabaseTargetGuard $databaseTargetGuard,
        private readonly JointRecoveryBundleService $bundleService,
    ) {}

    public function execute(
        bool $syntheticFlag,
        int $rehearsalRunId,
        ?string $operatorIdentifier,
        ?string $authorizationReference,
        ?string $connection = null,
    ): MigrationRecoveryRehearsal {
        if (! $syntheticFlag) {
            throw new MigrationRehearsalGuardException(
                'Joint recovery capture refused: restricted to isolated synthetic rehearsals and requires --synthetic.',
            );
        }

        $connectionName = $this->databaseTargetGuard->assertSafeForDestructiveTestOperation($connection);

        $authRef = $authorizationReference !== null ? trim($authorizationReference) : '';

        if ($authRef === '' || strlen($authRef) > 128) {
            throw new MigrationRehearsalGuardException(
                'Joint recovery capture refused: a non-blank --authorization-ref (up to 128 characters) is required.',
            );
        }

        $operator = $this->resolveOperator($connectionName, $operatorIdentifier);

        if (! Gate::forUser($operator)->allows('rehearse', MigrationRehearsalRun::class)) {
            throw new MigrationRehearsalGuardException(
                sprintf('Joint recovery capture refused: operator "%s" lacks activated migration authority.', $operator->email),
            );
        }

        $rehearsal = MigrationRehearsalRun::on($connectionName)->find($rehearsalRunId);

        if (! $rehearsal instanceof MigrationRehearsalRun) {
            throw new MigrationRehearsalGuardException(
                sprintf('Joint recovery capture refused: rehearsal run #%d does not exist.', $rehearsalRunId),
            );
        }

        if ($rehearsal->status !== MigrationRehearsalStatus::Completed) {
            throw new MigrationRehearsalGuardException(
                sprintf('Joint recovery capture refused: rehearsal run #%d must be completed before capturing a recovery bundle.', $rehearsal->id),
            );
        }

        $recoveryKey = 'rec-'.Str::lower(Str::random(12));
        $captured = $this->bundleService->captureBundle(
            connectionName: $connectionName,
            recoveryKey: $recoveryKey,
            datasetId: $rehearsal->dataset_id,
            rehearsalRunId: $rehearsal->id,
        );

        $proposedRto = max(1, (int) config('acms.migration_rehearsal.proposed_limits.max_recovery_duration_seconds', 300));
        $proposedRpo = max(0, (int) config('acms.migration_rehearsal.proposed_limits.max_rpo_seconds', 0));

        $record = new MigrationRecoveryRehearsal([
            'recovery_key' => $recoveryKey,
            'rehearsal_run_id' => $rehearsal->id,
            'dataset_id' => $rehearsal->dataset_id,
            'status' => RecoveryRehearsalStatus::Captured,
            'is_synthetic' => true,
            'authorization_reference' => $authRef,
            'initiated_by_user_id' => $operator->id,
            'bundle_disk' => $captured['bundleDisk'],
            'bundle_directory' => $captured['bundleDirectory'],
            'bundle_manifest_sha256' => $captured['bundleManifestSha256'],
            'database_snapshot_sha256' => $captured['databaseSnapshotSha256'],
            'private_objects_count' => $captured['privateObjectsCount'],
            'private_objects_total_bytes' => $captured['privateObjectsTotalBytes'],
            'capture_duration_ms' => $captured['captureDurationMs'],
            'restore_duration_ms' => null,
            'proposed_rto_limit_seconds' => $proposedRto,
            'proposed_rpo_limit_seconds' => $proposedRpo,
            'within_proposed_rto' => null,
            'counts_match_100_percent' => null,
            'signed_totals_match_100_percent' => null,
            'artifact_hashes_match_100_percent' => null,
            'ownership_and_denials_verified' => null,
            'pre_backup_verification' => $captured['preBackupVerification'],
            'post_restore_verification' => [],
            'authority_holds' => ['GATE-02', 'GATE-06'],
            'failure_summary' => null,
            'captured_at' => CarbonImmutable::now('UTC'),
            'restored_at' => null,
            'verified_at' => null,
        ]);
        $record->setConnection($connectionName);
        $record->save();

        return $record;
    }

    private function resolveOperator(string $connectionName, ?string $identifier): User
    {
        $normalized = $identifier !== null ? trim($identifier) : '';

        if ($normalized === '') {
            throw new MigrationRehearsalGuardException(
                'Joint recovery capture refused: an authorized --operator email or user ID is required.',
            );
        }

        $operator = ctype_digit($normalized)
            ? User::on($connectionName)->find((int) $normalized)
            : User::on($connectionName)->whereRaw('LOWER(email) = ?', [strtolower($normalized)])->first();

        if (! $operator instanceof User) {
            throw new MigrationRehearsalGuardException(
                sprintf('Joint recovery capture refused: operator "%s" was not found.', $normalized),
            );
        }

        return $operator;
    }
}
