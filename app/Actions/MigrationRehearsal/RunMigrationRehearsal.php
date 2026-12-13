<?php

namespace App\Actions\MigrationRehearsal;

use App\Actions\Certificates\ImportHistoricalCogsEvidence;
use App\Actions\LegacyStaging\ConvertLegacyMembers;
use App\Actions\LegacyStaging\ConvertLegacyObligations;
use App\Actions\LegacyStaging\ConvertLegacyPayments;
use App\Actions\LegacyStaging\PreserveLegacyElectionArchives;
use App\Actions\LegacyStaging\RecoverLegacyMedia;
use App\Actions\LegacyStaging\StageLegacyDataset;
use App\Enums\MigrationRehearsalMode;
use App\Enums\MigrationRehearsalStatus;
use App\Enums\MigrationRepairPolicyMode;
use App\Enums\MigrationReverseTransferStatus;
use App\Models\LegacyElectionArchive;
use App\Models\LegacyImportBatch;
use App\Models\MigrationRehearsalRun;
use App\Models\MigrationSourceFreeze;
use App\Models\User;
use App\Support\Certificates\HistoricalCogsManifestSafetyGuard;
use App\Support\Database\DatabaseTargetGuard;
use App\Support\LegacyStaging\LegacyElectionArchiveManifestGuard;
use App\Support\LegacyStaging\LegacyMediaManifestGuard;
use App\Support\LegacyStaging\LegacyStagingSafetyGuard;
use App\Support\MigrationRehearsal\CompleteManifestReconciliationBuilder;
use App\Support\MigrationRehearsal\MigrationRehearsalGuardException;
use App\Support\MigrationRehearsal\MigrationRehearsalResult;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Throwable;

class RunMigrationRehearsal
{
    /** @var list<string> */
    public const array PIPELINE_STAGES = [
        'stage_legacy',
        'convert_members',
        'convert_obligations',
        'convert_payments',
        'recover_media',
        'import_historical_cogs',
        'preserve_election_archives',
        'reconcile_manifest',
    ];

    public function __construct(
        private readonly DatabaseTargetGuard $databaseTargetGuard,
        private readonly LegacyStagingSafetyGuard $legacyStagingSafetyGuard,
        private readonly LegacyMediaManifestGuard $legacyMediaManifestGuard,
        private readonly HistoricalCogsManifestSafetyGuard $historicalCogsManifestSafetyGuard,
        private readonly LegacyElectionArchiveManifestGuard $electionArchiveManifestGuard,
        private readonly StageLegacyDataset $stageLegacyDataset,
        private readonly ConvertLegacyMembers $convertLegacyMembers,
        private readonly ConvertLegacyObligations $convertLegacyObligations,
        private readonly ConvertLegacyPayments $convertLegacyPayments,
        private readonly RecoverLegacyMedia $recoverLegacyMedia,
        private readonly ImportHistoricalCogsEvidence $importHistoricalCogs,
        private readonly PreserveLegacyElectionArchives $preserveElectionArchives,
        private readonly CompleteManifestReconciliationBuilder $reconciliationBuilder,
    ) {}

    public function execute(
        bool $syntheticFlag,
        MigrationRehearsalMode $mode,
        ?string $operatorIdentifier,
        ?string $authorizationReference,
        ?string $electionCustodianIdentifier = null,
        ?string $manifestPath = null,
        ?string $mediaManifestPath = null,
        ?string $historicalCogsManifestPath = null,
        ?string $electionArchivesManifestPath = null,
        ?int $resumeRehearsalId = null,
        ?string $interruptAfterStage = null,
        bool $simulatePreWriteAbort = false,
        ?string $connection = null,
    ): MigrationRehearsalResult {
        if (! $syntheticFlag) {
            throw new MigrationRehearsalGuardException(
                'Migration rehearsal refused: restricted to isolated synthetic datasets and requires --synthetic (GATE-02/GATE-06 hold; no live cutover authorized).',
            );
        }

        if (config('acms.migration_rehearsal.live_cutover_authorized') === true) {
            throw new MigrationRehearsalGuardException(
                'Migration rehearsal refused: live cutover is not permitted through the synthetic rehearsal pipeline.',
            );
        }

        $connectionName = $this->databaseTargetGuard->assertSafeForSyntheticLegacyStaging(
            connection: $connection,
            exceptionClass: MigrationRehearsalGuardException::class,
        );

        $authRef = $authorizationReference !== null ? trim($authorizationReference) : '';

        if ($authRef === '' || strlen($authRef) > 128) {
            throw new MigrationRehearsalGuardException(
                'Migration rehearsal refused: a non-blank --authorization-ref (up to 128 characters) is required.',
            );
        }

        if ($interruptAfterStage !== null && ! in_array($interruptAfterStage, self::PIPELINE_STAGES, true)) {
            throw new MigrationRehearsalGuardException(
                sprintf('Migration rehearsal refused: unsupported --interrupt-after stage "%s".', $interruptAfterStage),
            );
        }

        $operator = $this->resolveUser($connectionName, $operatorIdentifier, '--operator');

        if (! Gate::forUser($operator)->allows('rehearse', MigrationRehearsalRun::class)) {
            throw new MigrationRehearsalGuardException(
                sprintf('Migration rehearsal refused: operator "%s" lacks activated migration rehearsal authority.', $operator->email),
            );
        }

        $custodianIdentifier = ($electionCustodianIdentifier !== null && trim($electionCustodianIdentifier) !== '')
            ? $electionCustodianIdentifier
            : $operator->email;
        $electionCustodian = $this->resolveUser($connectionName, $custodianIdentifier, '--election-custodian');

        if (! Gate::forUser($electionCustodian)->allows('preserve', LegacyElectionArchive::class)) {
            throw new MigrationRehearsalGuardException(
                sprintf('Migration rehearsal refused: election custodian "%s" lacks activated election archive preservation authority.', $electionCustodian->email),
            );
        }

        $effectiveManifestPath = $manifestPath;

        if ($mode === MigrationRehearsalMode::ChangedInputFinalDelta && ($effectiveManifestPath === null || trim($effectiveManifestPath) === '')) {
            $defaultDelta = config('acms.migration_rehearsal.default_final_delta_manifest');
            $effectiveManifestPath = is_string($defaultDelta) ? $defaultDelta : null;
        }

        try {
            $validatedLegacy = $this->legacyStagingSafetyGuard->validateAndLoad(
                syntheticFlag: true,
                manifestPath: $effectiveManifestPath,
                expectedDatasetId: null,
                connection: $connectionName,
            );
            $legacyManifest = $validatedLegacy['manifest'];
            $datasetId = $legacyManifest->datasetId;

            $validatedMedia = $this->legacyMediaManifestGuard->validateAndLoad(
                manifestPath: $mediaManifestPath,
                expectedDatasetId: $datasetId,
            );

            $validatedHistoricalCogs = $this->historicalCogsManifestSafetyGuard->validateAndLoad(
                syntheticFlag: true,
                manifestPath: $historicalCogsManifestPath,
                operatorIdentifier: $operator->email,
                authorizationReference: $authRef,
                mappingVersion: null,
                expectedSha256: null,
                connection: $connectionName,
            );
            $historicalCogsManifest = $validatedHistoricalCogs['manifest'];

            $validatedElectionArchives = $this->electionArchiveManifestGuard->validateAndLoad(
                manifestPath: $electionArchivesManifestPath,
                expectedDatasetId: $datasetId,
            );
        } catch (Throwable $exception) {
            if ($exception instanceof MigrationRehearsalGuardException) {
                throw $exception;
            }

            throw new MigrationRehearsalGuardException($exception->getMessage(), 0, $exception);
        }

        $writerLockKey = 'acms:migration_rehearsal_writer:'.$datasetId;
        $lockAcquired = $this->tryAcquireWriterLock($connectionName, $writerLockKey);

        if (! $lockAcquired) {
            throw new MigrationRehearsalGuardException(
                sprintf('Migration rehearsal refused: another writer is currently active for dataset "%s" (one-writer lock held).', $datasetId),
            );
        }

        $run = null;

        try {
            $parentRun = null;
            $completedStages = [];
            $checkpointState = [];
            $stageResults = [];
            $existingBatchId = null;

            if ($mode === MigrationRehearsalMode::Resumed) {
                if ($resumeRehearsalId === null || $resumeRehearsalId <= 0) {
                    throw new MigrationRehearsalGuardException(
                        'Migration rehearsal resume refused: --resume-rehearsal=<id> is required for resumed mode.',
                    );
                }

                $parentRun = MigrationRehearsalRun::on($connectionName)->find($resumeRehearsalId);

                if (! $parentRun instanceof MigrationRehearsalRun) {
                    throw new MigrationRehearsalGuardException(
                        sprintf('Migration rehearsal resume refused: rehearsal run #%d does not exist.', $resumeRehearsalId),
                    );
                }

                if ($parentRun->status !== MigrationRehearsalStatus::Interrupted) {
                    throw new MigrationRehearsalGuardException(
                        sprintf('Migration rehearsal resume refused: rehearsal run #%d has status "%s", not "interrupted".', $parentRun->id, $parentRun->status->value),
                    );
                }

                if ($parentRun->dataset_id !== $datasetId || $parentRun->source_manifest_sha256 !== $legacyManifest->sourceSha256) {
                    throw new MigrationRehearsalGuardException(
                        sprintf('Migration rehearsal resume refused: source manifest drifted from interrupted run #%d.', $parentRun->id),
                    );
                }

                $existingBatchId = $parentRun->batch_id;
                $checkpointState = $parentRun->checkpoint_state;
                $stageResults = $parentRun->stage_results;

                if (is_string($parentRun->checkpoint_stage)) {
                    $stageIndex = array_search($parentRun->checkpoint_stage, self::PIPELINE_STAGES, true);

                    if (is_int($stageIndex)) {
                        $completedStages = array_slice(self::PIPELINE_STAGES, 0, $stageIndex + 1);
                    }
                }
            }

            $sourceFreeze = MigrationSourceFreeze::on($connectionName)
                ->where('dataset_id', $datasetId)
                ->first();

            $this->enforceSourceFreezeRules(
                mode: $mode,
                datasetId: $datasetId,
                sourceSha256: $legacyManifest->sourceSha256,
                sourceFreeze: $sourceFreeze,
            );

            $run = $this->createRunningRehearsal(
                connectionName: $connectionName,
                datasetId: $datasetId,
                batchId: $existingBatchId,
                parentRun: $parentRun,
                mode: $mode,
                operator: $operator,
                electionCustodian: $electionCustodian,
                authRef: $authRef,
                sourceManifestSha256: $legacyManifest->sourceSha256,
                mediaManifestSha256: $validatedMedia->manifestSha256,
                historicalCogsManifestSha256: $historicalCogsManifest->manifestSha256,
                electionArchiveManifestSha256: $validatedElectionArchives->manifestSha256,
                sourceFreeze: $sourceFreeze,
                checkpointState: $checkpointState,
                stageResults: $stageResults,
            );

            if ($simulatePreWriteAbort) {
                $now = CarbonImmutable::now('UTC');
                $run->setConnection($connectionName);
                $run->update([
                    'status' => MigrationRehearsalStatus::RolledBackPreWrite,
                    'checkpoint_stage' => 'preflight',
                    'failure_summary' => 'Pre-write abort triggered before operational writes; rolled back cleanly with zero operational or private-storage mutations.',
                    'failed_at' => $now,
                ]);
                $run->refresh();

                return new MigrationRehearsalResult(
                    run: $run,
                    isInterrupted: false,
                    rolledBackPreWrite: true,
                );
            }

            $batch = null;

            if ($existingBatchId !== null) {
                $batch = LegacyImportBatch::on($connectionName)->find($existingBatchId);
            }

            if (! in_array('stage_legacy', $completedStages, true) || ! $batch instanceof LegacyImportBatch) {
                $stagingResult = $this->stageLegacyDataset->execute(
                    syntheticFlag: true,
                    manifestPath: $effectiveManifestPath,
                    expectedDatasetId: $datasetId,
                    connection: $connectionName,
                    initiatedByUserId: $operator->id,
                );
                $batch = $stagingResult->batch;
                $checkpointState['batch_id'] = $batch->id;
                $stageResults['stage_legacy'] = [
                    'batchId' => $batch->id,
                    'sourceRecordCount' => $batch->source_record_count,
                    'stagedRecordCount' => $batch->staged_record_count,
                    'discrepancyCount' => $stagingResult->totalDiscrepancyCount,
                    'sourceSha256' => $batch->source_sha256,
                ];
                $run->setConnection($connectionName);
                $run->update([
                    'batch_id' => $batch->id,
                    'checkpoint_stage' => 'stage_legacy',
                    'checkpoint_state' => $checkpointState,
                    'stage_results' => $stageResults,
                ]);

                if ($interruptAfterStage === 'stage_legacy') {
                    return $this->interruptRun($connectionName, $run, 'stage_legacy', $checkpointState, $stageResults);
                }
            }

            if (! $run->operational_writes_started) {
                $now = CarbonImmutable::now('UTC');
                $run->setConnection($connectionName);
                $run->update([
                    'operational_writes_started' => true,
                    'operational_writes_started_at' => $now,
                    'repair_policy_mode' => MigrationRepairPolicyMode::ForwardRepairDefault,
                ]);
                $run->refresh();
            }

            if (! in_array('convert_members', $completedStages, true)) {
                $memberResult = $this->convertLegacyMembers->execute(
                    syntheticFlag: true,
                    batchId: $batch->id,
                    operatorIdentifier: $operator->email,
                    authorizationReference: $authRef.':MEMBERS',
                    connection: $connectionName,
                );
                $checkpointState['member_run_id'] = $memberResult->run->id;
                $stageResults['convert_members'] = [
                    'runId' => $memberResult->run->id,
                    'status' => $memberResult->run->status->value,
                    'total' => $memberResult->run->total_units_count,
                    'converted' => $memberResult->run->converted_units_count,
                    'reused' => $memberResult->run->reused_units_count,
                    'held' => $memberResult->run->held_units_count,
                    'excluded' => $memberResult->run->excluded_units_count,
                ];
                $run->setConnection($connectionName);
                $run->update([
                    'checkpoint_stage' => 'convert_members',
                    'checkpoint_state' => $checkpointState,
                    'stage_results' => $stageResults,
                ]);

                if ($interruptAfterStage === 'convert_members') {
                    return $this->interruptRun($connectionName, $run, 'convert_members', $checkpointState, $stageResults);
                }
            }

            if (! in_array('convert_obligations', $completedStages, true)) {
                $obligationResult = $this->convertLegacyObligations->execute(
                    syntheticFlag: true,
                    batchId: $batch->id,
                    operatorIdentifier: $operator->email,
                    authorizationReference: $authRef.':OBLIGATIONS',
                    connection: $connectionName,
                );
                $checkpointState['obligation_run_id'] = $obligationResult->run->id;
                $stageResults['convert_obligations'] = [
                    'runId' => $obligationResult->run->id,
                    'status' => $obligationResult->run->status->value,
                    'total' => $obligationResult->run->total_units_count,
                    'converted' => $obligationResult->run->converted_units_count,
                    'reused' => $obligationResult->run->reused_units_count,
                    'held' => $obligationResult->run->held_units_count,
                    'excluded' => $obligationResult->run->excluded_units_count,
                ];
                $run->setConnection($connectionName);
                $run->update([
                    'checkpoint_stage' => 'convert_obligations',
                    'checkpoint_state' => $checkpointState,
                    'stage_results' => $stageResults,
                ]);

                if ($interruptAfterStage === 'convert_obligations') {
                    return $this->interruptRun($connectionName, $run, 'convert_obligations', $checkpointState, $stageResults);
                }
            }

            if (! in_array('convert_payments', $completedStages, true)) {
                $paymentResult = $this->convertLegacyPayments->execute(
                    syntheticFlag: true,
                    batchId: $batch->id,
                    operatorIdentifier: $operator->email,
                    authorizationReference: $authRef.':PAYMENTS',
                    connection: $connectionName,
                );
                $checkpointState['payment_run_id'] = $paymentResult->run->id;
                $stageResults['convert_payments'] = [
                    'runId' => $paymentResult->run->id,
                    'status' => $paymentResult->run->status->value,
                    'total' => $paymentResult->run->total_units_count,
                    'converted' => $paymentResult->run->converted_units_count,
                    'reused' => $paymentResult->run->reused_units_count,
                    'held' => $paymentResult->run->held_units_count,
                    'excluded' => $paymentResult->run->excluded_units_count,
                ];
                $run->setConnection($connectionName);
                $run->update([
                    'checkpoint_stage' => 'convert_payments',
                    'checkpoint_state' => $checkpointState,
                    'stage_results' => $stageResults,
                ]);

                if ($interruptAfterStage === 'convert_payments') {
                    return $this->interruptRun($connectionName, $run, 'convert_payments', $checkpointState, $stageResults);
                }
            }

            if (! in_array('recover_media', $completedStages, true)) {
                $mediaResult = $this->recoverLegacyMedia->execute(
                    syntheticFlag: true,
                    batchId: $batch->id,
                    operatorIdentifier: $operator->email,
                    authorizationReference: $authRef.':MEDIA',
                    manifestPath: $mediaManifestPath,
                    connection: $connectionName,
                );
                $checkpointState['media_run_id'] = $mediaResult->run->id;
                $stageResults['recover_media'] = [
                    'runId' => $mediaResult->run->id,
                    'status' => $mediaResult->run->status->value,
                    'total' => $mediaResult->run->total_units_count,
                    'recovered' => $mediaResult->run->converted_units_count,
                    'reused' => $mediaResult->reusedCount,
                    'held' => $mediaResult->run->held_units_count,
                    'rejected' => $mediaResult->run->failed_units_count,
                ];
                $run->setConnection($connectionName);
                $run->update([
                    'checkpoint_stage' => 'recover_media',
                    'checkpoint_state' => $checkpointState,
                    'stage_results' => $stageResults,
                ]);

                if ($interruptAfterStage === 'recover_media') {
                    return $this->interruptRun($connectionName, $run, 'recover_media', $checkpointState, $stageResults);
                }
            }

            if (! in_array('import_historical_cogs', $completedStages, true)) {
                $cogsResult = $this->importHistoricalCogs->execute(
                    syntheticFlag: true,
                    manifestPath: $historicalCogsManifestPath,
                    operatorIdentifier: $operator->email,
                    authorizationReference: $authRef.':COGS',
                    connection: $connectionName,
                );
                $checkpointState['historical_cogs_run_id'] = $cogsResult->run->id;
                $stageResults['import_historical_cogs'] = [
                    'runId' => $cogsResult->run->id,
                    'status' => $cogsResult->run->status->value,
                    'total' => $cogsResult->run->total_records_count,
                    'imported' => $cogsResult->run->imported_count,
                    'unchanged' => $cogsResult->run->unchanged_count,
                    'issuedOriginal' => $cogsResult->run->issued_original_count,
                    'missingDocument' => $cogsResult->run->missing_document_count,
                    'conflictingNumber' => $cogsResult->run->conflicting_number_count,
                    'communicationOnly' => $cogsResult->run->communication_only_count,
                ];
                $run->setConnection($connectionName);
                $run->update([
                    'checkpoint_stage' => 'import_historical_cogs',
                    'checkpoint_state' => $checkpointState,
                    'stage_results' => $stageResults,
                ]);

                if ($interruptAfterStage === 'import_historical_cogs') {
                    return $this->interruptRun($connectionName, $run, 'import_historical_cogs', $checkpointState, $stageResults);
                }
            }

            if (! in_array('preserve_election_archives', $completedStages, true)) {
                $electionResult = $this->preserveElectionArchives->execute(
                    syntheticFlag: true,
                    batchId: $batch->id,
                    operatorIdentifier: $electionCustodian->email,
                    authorizationReference: $authRef.':ELECTIONS',
                    manifestPath: $electionArchivesManifestPath,
                    connection: $connectionName,
                );
                $checkpointState['election_archive_run_id'] = $electionResult->run->id;
                $stageResults['preserve_election_archives'] = [
                    'runId' => $electionResult->run->id,
                    'status' => $electionResult->run->status->value,
                    'total' => $electionResult->run->total_units_count,
                    'preserved' => $electionResult->preservedCount,
                    'reused' => $electionResult->reusedCount,
                    'absentRosters' => $electionResult->absentRosterCount,
                    'sealedBallots' => $electionResult->sealedBallotCount,
                ];
                $run->setConnection($connectionName);
                $run->update([
                    'checkpoint_stage' => 'preserve_election_archives',
                    'checkpoint_state' => $checkpointState,
                    'stage_results' => $stageResults,
                ]);

                if ($interruptAfterStage === 'preserve_election_archives') {
                    return $this->interruptRun($connectionName, $run, 'preserve_election_archives', $checkpointState, $stageResults);
                }
            }

            $reconciliation = $this->reconciliationBuilder->build(
                connectionName: $connectionName,
                batch: $batch,
                historicalCogsDatasetId: $historicalCogsManifest->datasetId,
                rehearsalRun: $run,
            );

            $now = CarbonImmutable::now('UTC');
            $isFinalDelta = $mode === MigrationRehearsalMode::ChangedInputFinalDelta;

            DB::connection($connectionName)->transaction(function () use (
                $connectionName,
                $run,
                $batch,
                $operator,
                $reconciliation,
                $checkpointState,
                $stageResults,
                $isFinalDelta,
                $legacyManifest,
                $sourceFreeze,
                $now,
            ): void {
                $run->setConnection($connectionName);
                $run->update([
                    'status' => MigrationRehearsalStatus::Completed,
                    'checkpoint_stage' => 'reconcile_manifest',
                    'checkpoint_state' => $checkpointState,
                    'stage_results' => $stageResults,
                    'manifest_source_total_count' => $reconciliation['sourceTotalCount'],
                    'manifest_operational_targets_count' => $reconciliation['operationalTargetsCount'],
                    'manifest_restricted_archives_count' => $reconciliation['restrictedArchivesCount'],
                    'manifest_approved_exclusions_count' => $reconciliation['approvedExclusionsCount'],
                    'manifest_unresolved_items_count' => $reconciliation['unresolvedItemsCount'],
                    'manifest_unaccounted_count' => $reconciliation['unaccountedCount'],
                    'reconciliation_snapshot' => $reconciliation['snapshot'],
                    'reverse_transfer_status' => $reconciliation['unaccountedCount'] === 0
                        ? MigrationReverseTransferStatus::HeldPendingReleaseAuthority
                        : MigrationReverseTransferStatus::BlockedPendingReconciliationAndAuthority,
                    'final_delta_applied' => $isFinalDelta,
                    'final_delta_manifest_sha256' => $isFinalDelta ? $legacyManifest->sourceSha256 : null,
                    'final_delta_applied_at' => $isFinalDelta ? $now : null,
                    'completed_at' => $now,
                ]);

                if ($isFinalDelta && $sourceFreeze instanceof MigrationSourceFreeze) {
                    $lockedFreeze = MigrationSourceFreeze::on($connectionName)
                        ->whereKey($sourceFreeze->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    if ($lockedFreeze->final_delta_applied) {
                        throw new MigrationRehearsalGuardException(
                            sprintf('Final delta already applied once for frozen dataset "%s".', $lockedFreeze->dataset_id),
                        );
                    }

                    $lockedFreeze->setConnection($connectionName);
                    $lockedFreeze->update([
                        'final_delta_applied' => true,
                        'final_delta_batch_id' => $batch->id,
                        'final_delta_manifest_sha256' => $legacyManifest->sourceSha256,
                        'final_delta_applied_by_user_id' => $operator->id,
                        'final_delta_applied_at' => $now,
                    ]);
                }
            });

            $run->refresh();

            return new MigrationRehearsalResult(
                run: $run,
                isInterrupted: false,
                rolledBackPreWrite: false,
            );
        } catch (Throwable $exception) {
            if ($run instanceof MigrationRehearsalRun && $run->status === MigrationRehearsalStatus::Running) {
                $now = CarbonImmutable::now('UTC');
                $run->setConnection($connectionName);
                $run->update([
                    'status' => $run->operational_writes_started
                        ? MigrationRehearsalStatus::Failed
                        : MigrationRehearsalStatus::RolledBackPreWrite,
                    'failure_summary' => substr($exception->getMessage(), 0, 1000),
                    'failed_at' => $now,
                ]);
            }

            if ($exception instanceof MigrationRehearsalGuardException) {
                throw $exception;
            }

            throw new MigrationRehearsalGuardException($exception->getMessage(), 0, $exception);
        } finally {
            $this->releaseWriterLock($connectionName, $writerLockKey);
        }
    }

    /**
     * @param  array<string, mixed>  $checkpointState
     * @param  array<string, mixed>  $stageResults
     */
    private function interruptRun(
        string $connectionName,
        MigrationRehearsalRun $run,
        string $stage,
        array $checkpointState,
        array $stageResults,
    ): MigrationRehearsalResult {
        $now = CarbonImmutable::now('UTC');
        $run->setConnection($connectionName);
        $run->update([
            'status' => MigrationRehearsalStatus::Interrupted,
            'checkpoint_stage' => $stage,
            'checkpoint_state' => $checkpointState,
            'stage_results' => $stageResults,
            'interrupted_at' => $now,
        ]);
        $run->refresh();

        return new MigrationRehearsalResult(
            run: $run,
            isInterrupted: true,
            rolledBackPreWrite: false,
        );
    }

    private function enforceSourceFreezeRules(
        MigrationRehearsalMode $mode,
        string $datasetId,
        string $sourceSha256,
        ?MigrationSourceFreeze $sourceFreeze,
    ): void {
        if ($mode === MigrationRehearsalMode::ChangedInputFinalDelta) {
            if (! $sourceFreeze instanceof MigrationSourceFreeze) {
                throw new MigrationRehearsalGuardException(
                    sprintf('Final delta refused: source dataset "%s" must be frozen before applying a final delta.', $datasetId),
                );
            }

            if ($sourceFreeze->final_delta_applied) {
                if ($sourceFreeze->final_delta_manifest_sha256 === $sourceSha256) {
                    throw new MigrationRehearsalGuardException(
                        sprintf('Final delta refused: identical final delta manifest (%s) has already been applied once for dataset "%s".', $sourceSha256, $datasetId),
                    );
                }

                throw new MigrationRehearsalGuardException(
                    sprintf('Final delta refused: conflicting second delta manifest rejected; frozen dataset "%s" already applied its single final delta.', $datasetId),
                );
            }

            if ($sourceFreeze->frozen_source_sha256 === $sourceSha256) {
                throw new MigrationRehearsalGuardException(
                    sprintf('Final delta refused: supplied manifest matches frozen snapshot (%s) with no delta changes.', $sourceSha256),
                );
            }

            return;
        }

        if ($sourceFreeze instanceof MigrationSourceFreeze) {
            $allowedSha = $sourceFreeze->final_delta_applied
                ? $sourceFreeze->final_delta_manifest_sha256
                : $sourceFreeze->frozen_source_sha256;

            if ($allowedSha !== null && ! hash_equals(strtolower($allowedSha), strtolower($sourceSha256))) {
                throw new MigrationRehearsalGuardException(
                    sprintf(
                        'Migration rehearsal refused: dataset "%s" is frozen (expected SHA-256 %s); unapproved post-freeze source mutation rejected.',
                        $datasetId,
                        $allowedSha,
                    ),
                );
            }
        }
    }

    /**
     * @param  array<string, mixed>  $checkpointState
     * @param  array<string, mixed>  $stageResults
     */
    private function createRunningRehearsal(
        string $connectionName,
        string $datasetId,
        ?int $batchId,
        ?MigrationRehearsalRun $parentRun,
        MigrationRehearsalMode $mode,
        User $operator,
        User $electionCustodian,
        string $authRef,
        string $sourceManifestSha256,
        string $mediaManifestSha256,
        string $historicalCogsManifestSha256,
        string $electionArchiveManifestSha256,
        ?MigrationSourceFreeze $sourceFreeze,
        array $checkpointState,
        array $stageResults,
    ): MigrationRehearsalRun {
        $now = CarbonImmutable::now('UTC');
        $rehearsalKey = sprintf('reh-%s-%s', $mode->value, Str::lower(Str::random(10)));

        try {
            return DB::connection($connectionName)->transaction(function () use (
                $connectionName,
                $rehearsalKey,
                $datasetId,
                $batchId,
                $parentRun,
                $mode,
                $operator,
                $electionCustodian,
                $authRef,
                $sourceManifestSha256,
                $mediaManifestSha256,
                $historicalCogsManifestSha256,
                $electionArchiveManifestSha256,
                $sourceFreeze,
                $checkpointState,
                $stageResults,
                $now,
            ): MigrationRehearsalRun {
                $existingActive = MigrationRehearsalRun::on($connectionName)
                    ->where('dataset_id', $datasetId)
                    ->where('status', MigrationRehearsalStatus::Running->value)
                    ->first();

                if ($existingActive instanceof MigrationRehearsalRun) {
                    throw new MigrationRehearsalGuardException(
                        sprintf('Migration rehearsal refused: run #%d is already active for dataset "%s" (one writer enforced).', $existingActive->id, $datasetId),
                    );
                }

                $alreadyWrote = $parentRun instanceof MigrationRehearsalRun && $parentRun->operational_writes_started;

                $run = new MigrationRehearsalRun([
                    'rehearsal_key' => $rehearsalKey,
                    'dataset_id' => $datasetId,
                    'batch_id' => $batchId,
                    'parent_rehearsal_run_id' => $parentRun?->id,
                    'run_mode' => $mode,
                    'status' => MigrationRehearsalStatus::Running,
                    'is_synthetic' => true,
                    'live_cutover_authorized' => false,
                    'authorization_reference' => $authRef,
                    'initiated_by_user_id' => $operator->id,
                    'election_custodian_user_id' => $electionCustodian->id,
                    'source_manifest_sha256' => $sourceManifestSha256,
                    'media_manifest_sha256' => $mediaManifestSha256,
                    'historical_cogs_manifest_sha256' => $historicalCogsManifestSha256,
                    'election_archive_manifest_sha256' => $electionArchiveManifestSha256,
                    'source_frozen_at' => $sourceFreeze?->frozen_at,
                    'source_freeze_digest_sha256' => $sourceFreeze?->freeze_digest_sha256,
                    'source_frozen_by_user_id' => $sourceFreeze?->frozen_by_user_id,
                    'final_delta_applied' => false,
                    'final_delta_manifest_sha256' => null,
                    'final_delta_applied_at' => null,
                    'operational_writes_started' => $alreadyWrote,
                    'operational_writes_started_at' => $alreadyWrote ? ($parentRun->operational_writes_started_at ?? $now) : null,
                    'repair_policy_mode' => $alreadyWrote
                        ? MigrationRepairPolicyMode::ForwardRepairDefault
                        : MigrationRepairPolicyMode::PreWriteRollbackAvailable,
                    'reverse_transfer_status' => MigrationReverseTransferStatus::BlockedPendingReconciliationAndAuthority,
                    'checkpoint_stage' => $parentRun?->checkpoint_stage,
                    'checkpoint_state' => $checkpointState,
                    'stage_results' => $stageResults,
                    'authority_holds' => ['GATE-02', 'GATE-06'],
                    'started_at' => $now,
                ]);
                $run->setConnection($connectionName);
                $run->save();

                return $run;
            });
        } catch (QueryException $exception) {
            if ((string) ($exception->errorInfo[0] ?? $exception->getCode()) === '23505') {
                throw new MigrationRehearsalGuardException(
                    sprintf('Migration rehearsal refused: another writer is already active for dataset "%s".', $datasetId),
                );
            }

            throw $exception;
        }
    }

    private function resolveUser(string $connectionName, ?string $identifier, string $flag): User
    {
        $normalized = $identifier !== null ? trim($identifier) : '';

        if ($normalized === '') {
            throw new MigrationRehearsalGuardException(
                sprintf('Migration rehearsal refused: a valid %s email or user ID is required.', $flag),
            );
        }

        $user = ctype_digit($normalized)
            ? User::on($connectionName)->find((int) $normalized)
            : User::on($connectionName)->whereRaw('LOWER(email) = ?', [strtolower($normalized)])->first();

        if (! $user instanceof User) {
            throw new MigrationRehearsalGuardException(
                sprintf('Migration rehearsal refused: %s "%s" was not found.', $flag, $normalized),
            );
        }

        return $user;
    }

    private function tryAcquireWriterLock(string $connectionName, string $lockKey): bool
    {
        $row = DB::connection($connectionName)->selectOne('SELECT pg_try_advisory_lock(hashtext(?)) AS acquired', [$lockKey]);

        return is_object($row) && isset($row->acquired) && filter_var($row->acquired, FILTER_VALIDATE_BOOLEAN);
    }

    private function releaseWriterLock(string $connectionName, string $lockKey): void
    {
        try {
            DB::connection($connectionName)->selectOne('SELECT pg_advisory_unlock(hashtext(?))', [$lockKey]);
        } catch (Throwable) {
        }
    }
}
