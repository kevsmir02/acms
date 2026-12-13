<?php

namespace App\Actions\MigrationRehearsal;

use App\Enums\RecoveryRehearsalStatus;
use App\Models\MigrationRecoveryRehearsal;
use App\Models\MigrationRehearsalRun;
use App\Models\User;
use App\Support\Database\DatabaseTargetGuard;
use App\Support\MigrationRehearsal\JointRecoveryBundleService;
use App\Support\MigrationRehearsal\MigrationRehearsalGuardException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Throwable;

class RestoreAndVerifyJointRecovery
{
    public function __construct(
        private readonly DatabaseTargetGuard $databaseTargetGuard,
        private readonly JointRecoveryBundleService $bundleService,
    ) {}

    public function execute(
        bool $syntheticFlag,
        int $recoveryRehearsalId,
        ?string $operatorIdentifier,
        ?string $authorizationReference,
        ?string $connection = null,
    ): MigrationRecoveryRehearsal {
        if (! $syntheticFlag) {
            throw new MigrationRehearsalGuardException(
                'Joint recovery restore refused: restricted to isolated synthetic rehearsals and requires --synthetic.',
            );
        }

        $connectionName = $this->databaseTargetGuard->assertSafeForDestructiveTestOperation($connection);

        $authRef = $authorizationReference !== null ? trim($authorizationReference) : '';

        if ($authRef === '' || strlen($authRef) > 128) {
            throw new MigrationRehearsalGuardException(
                'Joint recovery restore refused: a non-blank --authorization-ref (up to 128 characters) is required.',
            );
        }

        $operator = $this->resolveOperator($connectionName, $operatorIdentifier);

        if (! Gate::forUser($operator)->allows('rehearse', MigrationRehearsalRun::class)) {
            throw new MigrationRehearsalGuardException(
                sprintf('Joint recovery restore refused: operator "%s" lacks activated migration authority.', $operator->email),
            );
        }

        $recovery = MigrationRecoveryRehearsal::on($connectionName)->find($recoveryRehearsalId);

        if (! $recovery instanceof MigrationRecoveryRehearsal) {
            throw new MigrationRehearsalGuardException(
                sprintf('Joint recovery restore refused: recovery rehearsal #%d does not exist.', $recoveryRehearsalId),
            );
        }

        try {
            $result = $this->bundleService->restoreAndVerify($connectionName, $recovery);
            $now = CarbonImmutable::now('UTC');

            $allPassed = $result['countsMatch100Percent']
                && $result['signedTotalsMatch100Percent']
                && $result['artifactHashesMatch100Percent']
                && $result['ownershipAndDenialsVerified'];

            $recovery->setConnection($connectionName);
            $recovery->update([
                'status' => $allPassed ? RecoveryRehearsalStatus::Verified : RecoveryRehearsalStatus::Failed,
                'restore_duration_ms' => $result['restoreDurationMs'],
                'within_proposed_rto' => $result['withinProposedRto'],
                'counts_match_100_percent' => $result['countsMatch100Percent'],
                'signed_totals_match_100_percent' => $result['signedTotalsMatch100Percent'],
                'artifact_hashes_match_100_percent' => $result['artifactHashesMatch100Percent'],
                'ownership_and_denials_verified' => $result['ownershipAndDenialsVerified'],
                'post_restore_verification' => $result['postRestoreVerification'],
                'failure_summary' => $allPassed ? null : 'Post-restore verification detected a mismatch in counts, signed totals, artifact hashes, or access controls.',
                'restored_at' => $now,
                'verified_at' => $allPassed ? $now : null,
            ]);
            $recovery->refresh();

            if (! $allPassed) {
                throw new MigrationRehearsalGuardException($recovery->failure_summary ?? 'Post-restore verification failed.');
            }

            return $recovery;
        } catch (Throwable $exception) {
            $recovery->setConnection($connectionName);
            $recovery->update([
                'status' => RecoveryRehearsalStatus::Failed,
                'failure_summary' => substr($exception->getMessage(), 0, 1000),
            ]);

            if ($exception instanceof MigrationRehearsalGuardException) {
                throw $exception;
            }

            throw new MigrationRehearsalGuardException($exception->getMessage(), 0, $exception);
        }
    }

    private function resolveOperator(string $connectionName, ?string $identifier): User
    {
        $normalized = $identifier !== null ? trim($identifier) : '';

        if ($normalized === '') {
            throw new MigrationRehearsalGuardException(
                'Joint recovery restore refused: an authorized --operator email or user ID is required.',
            );
        }

        $operator = ctype_digit($normalized)
            ? User::on($connectionName)->find((int) $normalized)
            : User::on($connectionName)->whereRaw('LOWER(email) = ?', [strtolower($normalized)])->first();

        if (! $operator instanceof User) {
            throw new MigrationRehearsalGuardException(
                sprintf('Joint recovery restore refused: operator "%s" was not found.', $normalized),
            );
        }

        return $operator;
    }
}
