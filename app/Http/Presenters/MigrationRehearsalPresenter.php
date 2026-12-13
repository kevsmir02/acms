<?php

namespace App\Http\Presenters;

use App\Models\MigrationRecoveryRehearsal;
use App\Models\MigrationRehearsalRun;
use App\Models\MigrationSourceFreeze;
use Illuminate\Support\Collection;

class MigrationRehearsalPresenter
{
    /**
     * @param  Collection<int, MigrationRehearsalRun>  $rehearsals
     * @param  Collection<int, MigrationSourceFreeze>  $sourceFreezes
     * @param  Collection<int, MigrationRecoveryRehearsal>  $recoveryRehearsals
     * @return array<string, mixed>
     */
    public static function indexPage(
        Collection $rehearsals,
        Collection $sourceFreezes,
        Collection $recoveryRehearsals,
    ): array {
        return [
            'authorityHolds' => self::authorityHoldsPayload(),
            'proposedLimits' => [
                'maxRecoveryDurationSeconds' => (int) config('acms.migration_rehearsal.proposed_limits.max_recovery_duration_seconds', 300),
                'maxRpoSeconds' => (int) config('acms.migration_rehearsal.proposed_limits.max_rpo_seconds', 0),
                'maxCutoverDowntimeSeconds' => (int) config('acms.migration_rehearsal.proposed_limits.max_cutover_downtime_seconds', 900),
            ],
            'rehearsals' => $rehearsals->map(
                static fn (MigrationRehearsalRun $run): array => self::rehearsalSummary($run),
            )->values()->all(),
            'sourceFreezes' => $sourceFreezes->map(
                static fn (MigrationSourceFreeze $freeze): array => self::sourceFreezeRow($freeze),
            )->values()->all(),
            'recoveryRehearsals' => $recoveryRehearsals->map(
                static fn (MigrationRecoveryRehearsal $recovery): array => self::recoveryRow($recovery),
            )->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function showPage(
        MigrationRehearsalRun $run,
        ?MigrationSourceFreeze $sourceFreeze,
    ): array {
        return [
            'authorityHolds' => self::authorityHoldsPayload(),
            'rehearsal' => [
                ...self::rehearsalSummary($run),
                'mediaManifestSha256' => $run->media_manifest_sha256,
                'historicalCogsManifestSha256' => $run->historical_cogs_manifest_sha256,
                'electionArchiveManifestSha256' => $run->election_archive_manifest_sha256,
                'sourceFrozenAt' => $run->source_frozen_at?->toIso8601String(),
                'sourceFreezeDigestSha256' => $run->source_freeze_digest_sha256,
                'finalDeltaManifestSha256' => $run->final_delta_manifest_sha256,
                'finalDeltaAppliedAt' => $run->final_delta_applied_at?->toIso8601String(),
                'operationalWritesStartedAt' => $run->operational_writes_started_at?->toIso8601String(),
                'electionCustodianEmail' => $run->electionCustodianUser?->email,
                'checkpointState' => $run->checkpoint_state,
                'stageResults' => $run->stage_results,
                'reconciliationSnapshot' => $run->reconciliation_snapshot,
                'failureSummary' => $run->failure_summary,
                'recoveryRehearsals' => $run->recoveryRehearsals->map(
                    static fn (MigrationRecoveryRehearsal $recovery): array => self::recoveryRow($recovery),
                )->values()->all(),
            ],
            'sourceFreeze' => $sourceFreeze instanceof MigrationSourceFreeze ? self::sourceFreezeRow($sourceFreeze) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function authorityHoldsPayload(): array
    {
        return [
            'gates' => ['GATE-02', 'GATE-06'],
            'liveCutoverAuthorized' => false,
            'forwardRepairDefaultAfterWrites' => true,
            'reverseTransferRequiresReconciliationAndAuthority' => true,
            'reverseTransferReleaseAuthorityApproved' => false,
            'notice' => 'No live cutover authorized. Synthetic rehearsal and joint recovery evidence confer no production authority. After operational writes occur, ACMS defaults to forward repair; reverse transfer remains held pending completed rehearsed reconciliation and explicit release authority under GATE-02 and GATE-06.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function rehearsalSummary(MigrationRehearsalRun $run): array
    {
        return [
            'id' => (string) $run->id,
            'rehearsalKey' => $run->rehearsal_key,
            'datasetId' => $run->dataset_id,
            'batchId' => $run->batch_id !== null ? (string) $run->batch_id : null,
            'parentRehearsalRunId' => $run->parent_rehearsal_run_id !== null ? (string) $run->parent_rehearsal_run_id : null,
            'runMode' => $run->run_mode->value,
            'runModeLabel' => $run->run_mode->label(),
            'status' => $run->status->value,
            'statusLabel' => $run->status->label(),
            'isSynthetic' => $run->is_synthetic,
            'liveCutoverAuthorized' => $run->live_cutover_authorized,
            'authorizationReference' => $run->authorization_reference,
            'initiatedByEmail' => $run->initiatedByUser?->email,
            'sourceManifestSha256' => $run->source_manifest_sha256,
            'finalDeltaApplied' => $run->final_delta_applied,
            'operationalWritesStarted' => $run->operational_writes_started,
            'repairPolicyMode' => $run->repair_policy_mode->value,
            'repairPolicyLabel' => $run->repair_policy_mode->label(),
            'reverseTransferStatus' => $run->reverse_transfer_status->value,
            'reverseTransferLabel' => $run->reverse_transfer_status->label(),
            'checkpointStage' => $run->checkpoint_stage,
            'manifestSourceTotalCount' => $run->manifest_source_total_count,
            'manifestOperationalTargetsCount' => $run->manifest_operational_targets_count,
            'manifestRestrictedArchivesCount' => $run->manifest_restricted_archives_count,
            'manifestApprovedExclusionsCount' => $run->manifest_approved_exclusions_count,
            'manifestUnresolvedItemsCount' => $run->manifest_unresolved_items_count,
            'manifestUnaccountedCount' => $run->manifest_unaccounted_count,
            'authorityHolds' => $run->authority_holds,
            'startedAt' => $run->started_at->toIso8601String(),
            'interruptedAt' => $run->interrupted_at?->toIso8601String(),
            'completedAt' => $run->completed_at?->toIso8601String(),
            'failedAt' => $run->failed_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function sourceFreezeRow(MigrationSourceFreeze $freeze): array
    {
        return [
            'id' => (string) $freeze->id,
            'datasetId' => $freeze->dataset_id,
            'rehearsalRunId' => $freeze->rehearsal_run_id !== null ? (string) $freeze->rehearsal_run_id : null,
            'frozenBatchId' => (string) $freeze->frozen_batch_id,
            'frozenSourceSha256' => $freeze->frozen_source_sha256,
            'freezeDigestSha256' => $freeze->freeze_digest_sha256,
            'authorizationReference' => $freeze->authorization_reference,
            'frozenByEmail' => $freeze->frozenByUser?->email,
            'frozenAt' => $freeze->frozen_at->toIso8601String(),
            'finalDeltaApplied' => $freeze->final_delta_applied,
            'finalDeltaBatchId' => $freeze->final_delta_batch_id !== null ? (string) $freeze->final_delta_batch_id : null,
            'finalDeltaManifestSha256' => $freeze->final_delta_manifest_sha256,
            'finalDeltaAppliedByEmail' => $freeze->finalDeltaAppliedByUser?->email,
            'finalDeltaAppliedAt' => $freeze->final_delta_applied_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function recoveryRow(MigrationRecoveryRehearsal $recovery): array
    {
        return [
            'id' => (string) $recovery->id,
            'recoveryKey' => $recovery->recovery_key,
            'rehearsalRunId' => $recovery->rehearsal_run_id !== null ? (string) $recovery->rehearsal_run_id : null,
            'datasetId' => $recovery->dataset_id,
            'status' => $recovery->status->value,
            'statusLabel' => $recovery->status->label(),
            'authorizationReference' => $recovery->authorization_reference,
            'initiatedByEmail' => $recovery->initiatedByUser?->email,
            'bundleDisk' => $recovery->bundle_disk,
            'bundleDirectory' => $recovery->bundle_directory,
            'bundleManifestSha256' => $recovery->bundle_manifest_sha256,
            'databaseSnapshotSha256' => $recovery->database_snapshot_sha256,
            'privateObjectsCount' => $recovery->private_objects_count,
            'privateObjectsTotalBytes' => $recovery->private_objects_total_bytes,
            'captureDurationMs' => $recovery->capture_duration_ms,
            'restoreDurationMs' => $recovery->restore_duration_ms,
            'proposedRtoLimitSeconds' => $recovery->proposed_rto_limit_seconds,
            'proposedRpoLimitSeconds' => $recovery->proposed_rpo_limit_seconds,
            'withinProposedRto' => $recovery->within_proposed_rto,
            'countsMatch100Percent' => $recovery->counts_match_100_percent,
            'signedTotalsMatch100Percent' => $recovery->signed_totals_match_100_percent,
            'artifactHashesMatch100Percent' => $recovery->artifact_hashes_match_100_percent,
            'ownershipAndDenialsVerified' => $recovery->ownership_and_denials_verified,
            'preBackupVerification' => $recovery->pre_backup_verification,
            'postRestoreVerification' => $recovery->post_restore_verification,
            'failureSummary' => $recovery->failure_summary,
            'capturedAt' => $recovery->captured_at->toIso8601String(),
            'restoredAt' => $recovery->restored_at?->toIso8601String(),
            'verifiedAt' => $recovery->verified_at?->toIso8601String(),
        ];
    }
}
