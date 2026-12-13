<?php

namespace App\Actions\MigrationRehearsal;

use App\Enums\MigrationRehearsalStatus;
use App\Models\MigrationRehearsalRun;
use App\Models\User;
use App\Support\Database\DatabaseTargetGuard;
use App\Support\MigrationRehearsal\CutoverPolicyEvaluationResult;
use App\Support\MigrationRehearsal\MigrationRehearsalGuardException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;

class EvaluateCutoverRollbackPolicy
{
    public function __construct(
        private readonly DatabaseTargetGuard $databaseTargetGuard,
    ) {}

    public function execute(
        bool $syntheticFlag,
        int $rehearsalRunId,
        string $action,
        ?string $operatorIdentifier,
        ?string $connection = null,
    ): CutoverPolicyEvaluationResult {
        if (! $syntheticFlag) {
            throw new MigrationRehearsalGuardException(
                'Cutover policy evaluation refused: restricted to synthetic rehearsal runs and requires --synthetic.',
            );
        }

        $connectionName = $this->databaseTargetGuard->assertSafeForSyntheticLegacyStaging(
            connection: $connection,
            exceptionClass: MigrationRehearsalGuardException::class,
        );

        $normalizedAction = strtolower(trim($action));

        if (! in_array($normalizedAction, ['rollback', 'reverse_transfer'], true)) {
            throw new MigrationRehearsalGuardException(
                sprintf('Cutover policy evaluation refused: unsupported action "%s". Use "rollback" or "reverse_transfer".', $action),
            );
        }

        $operator = $this->resolveOperator($connectionName, $operatorIdentifier);

        if (! Gate::forUser($operator)->allows('rehearse', MigrationRehearsalRun::class)) {
            throw new MigrationRehearsalGuardException(
                sprintf('Cutover policy evaluation refused: operator "%s" lacks activated migration authority.', $operator->email),
            );
        }

        $run = MigrationRehearsalRun::on($connectionName)->find($rehearsalRunId);

        if (! $run instanceof MigrationRehearsalRun) {
            throw new MigrationRehearsalGuardException(
                sprintf('Cutover policy evaluation refused: rehearsal run #%d does not exist.', $rehearsalRunId),
            );
        }

        if ($normalizedAction === 'rollback') {
            if (! $run->operational_writes_started) {
                if ($run->status === MigrationRehearsalStatus::Running || $run->status === MigrationRehearsalStatus::Interrupted) {
                    $run->setConnection($connectionName);
                    $run->update([
                        'status' => MigrationRehearsalStatus::RolledBackPreWrite,
                        'failure_summary' => 'Pre-write rollback executed before any operational or private-storage writes occurred.',
                        'failed_at' => CarbonImmutable::now('UTC'),
                    ]);
                    $run->refresh();
                }

                return new CutoverPolicyEvaluationResult(
                    run: $run,
                    action: 'rollback',
                    allowed: true,
                    decisionCode: 'pre_write_rollback_permitted',
                    message: sprintf(
                        'Pre-write rollback permitted for rehearsal #%d: zero operational or private-storage writes occurred.',
                        $run->id,
                    ),
                );
            }

            return new CutoverPolicyEvaluationResult(
                run: $run,
                action: 'rollback',
                allowed: false,
                decisionCode: 'post_write_rollback_refused_forward_repair_default',
                message: sprintf(
                    'Rollback refused for rehearsal #%d: operational writes already started; ACMS defaults to forward repair after writes.',
                    $run->id,
                ),
            );
        }

        $isReconciled = $run->status === MigrationRehearsalStatus::Completed
            && $run->manifest_unaccounted_count === 0;

        if (! $isReconciled) {
            return new CutoverPolicyEvaluationResult(
                run: $run,
                action: 'reverse_transfer',
                allowed: false,
                decisionCode: 'reverse_transfer_blocked_unreconciled',
                message: sprintf(
                    'Reverse transfer refused for rehearsal #%d: requires completed rehearsed reconciliation AND explicit GATE-02/GATE-06 release authority.',
                    $run->id,
                ),
            );
        }

        if (! Gate::forUser($operator)->allows('executeReverseTransfer', $run)) {
            return new CutoverPolicyEvaluationResult(
                run: $run,
                action: 'reverse_transfer',
                allowed: false,
                decisionCode: 'reverse_transfer_held_gate_02_release_authority',
                message: sprintf(
                    'Reverse transfer held for reconciled rehearsal #%d: explicit release authority under GATE-02 and GATE-06 is not granted; default to forward repair.',
                    $run->id,
                ),
            );
        }

        return new CutoverPolicyEvaluationResult(
            run: $run,
            action: 'reverse_transfer',
            allowed: false,
            decisionCode: 'reverse_transfer_synthetic_hold',
            message: 'Reverse transfer remains unavailable in synthetic rehearsal environments.',
        );
    }

    private function resolveOperator(string $connectionName, ?string $identifier): User
    {
        $normalized = $identifier !== null ? trim($identifier) : '';

        if ($normalized === '') {
            throw new MigrationRehearsalGuardException(
                'Cutover policy evaluation refused: an authorized --operator email or user ID is required.',
            );
        }

        $operator = ctype_digit($normalized)
            ? User::on($connectionName)->find((int) $normalized)
            : User::on($connectionName)->whereRaw('LOWER(email) = ?', [strtolower($normalized)])->first();

        if (! $operator instanceof User) {
            throw new MigrationRehearsalGuardException(
                sprintf('Cutover policy evaluation refused: operator "%s" was not found.', $normalized),
            );
        }

        return $operator;
    }
}
