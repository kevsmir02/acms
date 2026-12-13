<?php

namespace App\Actions\LegacyStaging;

use App\Enums\LegacyConversionRunStatus;
use App\Enums\LegacyConversionScope;
use App\Enums\LegacyElectionArchiveRunAction;
use App\Enums\LegacyElectionCountScope;
use App\Enums\LegacyElectionCustodyStatus;
use App\Enums\LegacyElectionRosterDisposition;
use App\Enums\LegacyImportBatchStatus;
use App\Models\LegacyConversionRun;
use App\Models\LegacyElectionArchive;
use App\Models\LegacyElectionArchiveBallotEvidence;
use App\Models\LegacyElectionArchiveCandidate;
use App\Models\LegacyElectionArchiveCount;
use App\Models\LegacyElectionArchiveRosterEntry;
use App\Models\LegacyElectionArchiveRunItem;
use App\Models\LegacyIdentityCandidate;
use App\Models\LegacyImportBatch;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Models\User;
use App\Support\Database\DatabaseTargetGuard;
use App\Support\LegacyStaging\LegacyConversionGuardException;
use App\Support\LegacyStaging\LegacyConversionSnapshotHasher;
use App\Support\LegacyStaging\LegacyElectionArchiveManifestGuard;
use App\Support\LegacyStaging\LegacyElectionArchivePreservationResult;
use App\Support\LegacyStaging\LegacyElectionArchiveStorage;
use App\Support\LegacyStaging\LegacyReconciliationReportBuilder;
use App\Support\LegacyStaging\ValidatedElectionArchiveEntry;
use App\Support\LegacyStaging\ValidatedElectionArchiveManifest;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Throwable;

class PreserveLegacyElectionArchives
{
    /** @var list<string> */
    public const array SUPPORTED_MAPPING_VERSIONS = ['election-archives-v1'];

    public const string DEFAULT_MAPPING_VERSION = 'election-archives-v1';

    /** @var list<string> */
    public const array AUTHORITY_GATES = ['GATE-01', 'GATE-06'];

    public function __construct(
        private readonly DatabaseTargetGuard $databaseTargetGuard,
        private readonly LegacyReconciliationReportBuilder $reportBuilder,
        private readonly LegacyConversionSnapshotHasher $snapshotHasher,
        private readonly LegacyElectionArchiveManifestGuard $manifestGuard,
        private readonly LegacyElectionArchiveStorage $archiveStorage,
    ) {}

    public function execute(
        bool $syntheticFlag,
        ?int $batchId,
        ?string $operatorIdentifier,
        ?string $authorizationReference,
        ?string $manifestPath = null,
        ?string $mappingVersion = null,
        ?string $expectedSha256 = null,
        ?string $connection = null,
    ): LegacyElectionArchivePreservationResult {
        $auth = $this->validateAuthorization(
            syntheticFlag: $syntheticFlag,
            batchId: $batchId,
            operatorIdentifier: $operatorIdentifier,
            authorizationReference: $authorizationReference,
            mappingVersion: $mappingVersion,
            expectedSha256: $expectedSha256,
            connection: $connection,
        );

        $connectionName = $auth['connectionName'];
        $batch = $auth['batch'];
        $operator = $auth['operator'];
        $authRef = $auth['authorizationReference'];
        $effectiveMappingVersion = $auth['mappingVersion'];

        $manifest = $this->manifestGuard->validateAndLoad(
            manifestPath: $manifestPath,
            expectedDatasetId: $batch->dataset_id,
        );

        $dispositionsSha256 = $this->snapshotHasher->hashBatchDispositions(
            discrepancies: LegacyReconciliationDiscrepancy::on($connectionName)
                ->where('batch_id', $batch->id)
                ->get(),
            identityCandidates: LegacyIdentityCandidate::on($connectionName)
                ->where('legacy_source_dataset', $batch->dataset_id)
                ->get(),
        );
        $lockKey = sprintf('acms:legacy_conversion:%d:%s', $batch->id, LegacyConversionScope::ElectionArchives->value);

        try {
            $run = DB::connection($connectionName)->transaction(function () use (
                $connectionName,
                $lockKey,
                $batch,
                $operator,
                $authRef,
                $effectiveMappingVersion,
                $manifest,
                $dispositionsSha256,
            ): LegacyConversionRun {
                DB::connection($connectionName)->statement('SELECT pg_advisory_xact_lock(hashtext(?))', [$lockKey]);

                $existingActive = LegacyConversionRun::on($connectionName)
                    ->where('batch_id', $batch->id)
                    ->where('conversion_scope', LegacyConversionScope::ElectionArchives->value)
                    ->where('status', LegacyConversionRunStatus::Running->value)
                    ->exists();

                if ($existingActive) {
                    throw new LegacyConversionGuardException(
                        sprintf(
                            'Legacy election archive preservation refused: an election_archives run is already active for batch #%d.',
                            $batch->id,
                        ),
                    );
                }

                return LegacyConversionRun::on($connectionName)->create([
                    'batch_id' => $batch->id,
                    'conversion_scope' => LegacyConversionScope::ElectionArchives,
                    'mapping_version' => $effectiveMappingVersion,
                    'is_synthetic' => true,
                    'source_dataset_id' => $batch->dataset_id,
                    'source_sha256' => $batch->source_sha256,
                    'input_snapshot_sha256' => $manifest->manifestSha256,
                    'dispositions_snapshot_sha256' => $dispositionsSha256,
                    'authorization_reference' => $authRef,
                    'initiated_by_user_id' => $operator->id,
                    'status' => LegacyConversionRunStatus::Running,
                    'total_units_count' => count($manifest->elections),
                    'converted_units_count' => 0,
                    'reused_units_count' => 0,
                    'held_units_count' => 0,
                    'excluded_units_count' => 0,
                    'failed_units_count' => 0,
                    'started_at' => now(),
                ]);
            });
        } catch (QueryException $exception) {
            if ($this->isActiveRunConstraintViolation($exception)) {
                throw new LegacyConversionGuardException(
                    sprintf(
                        'Legacy election archive preservation refused: an election_archives run is already active for batch #%d.',
                        $batch->id,
                    ),
                );
            }

            throw $exception;
        }

        $preservedCount = 0;
        $reusedCount = 0;
        $absentRosterCount = 0;
        $unresolvedCandidateCount = 0;
        $repeatedGroupCount = 0;
        $sealedBallotCount = 0;

        try {
            foreach ($manifest->elections as $entry) {
                $unitOutcome = $this->preserveSingleElection(
                    connectionName: $connectionName,
                    lockKey: $lockKey,
                    batch: $batch,
                    run: $run,
                    manifest: $manifest,
                    entry: $entry,
                );

                if ($unitOutcome['action'] === LegacyElectionArchiveRunAction::Preserved) {
                    $preservedCount++;
                } else {
                    $reusedCount++;
                }

                if ($entry->rosterDisposition === LegacyElectionRosterDisposition::Absent) {
                    $absentRosterCount++;
                }

                $unresolvedCandidateCount += $unitOutcome['unresolvedCandidateCount'];
                $repeatedGroupCount += $unitOutcome['repeatedGroupCount'];
                $sealedBallotCount += $unitOutcome['sealedBallotCount'];
            }

            $lastElection = $manifest->elections !== [] ? $manifest->elections[count($manifest->elections) - 1] : null;

            $run->setConnection($connectionName);
            $run->update([
                'status' => LegacyConversionRunStatus::Completed,
                'converted_units_count' => $preservedCount,
                'reused_units_count' => $reusedCount,
                'held_units_count' => 0,
                'excluded_units_count' => 0,
                'failed_units_count' => 0,
                'last_processed_cursor' => $lastElection?->stableElectionKey,
                'completed_at' => now(),
            ]);
            $run->refresh();
        } catch (Throwable $exception) {
            $run->setConnection($connectionName);
            $run->update([
                'status' => LegacyConversionRunStatus::Failed,
                'converted_units_count' => $preservedCount,
                'reused_units_count' => $reusedCount,
                'failed_units_count' => max(1, count($manifest->elections) - ($preservedCount + $reusedCount)),
                'failure_summary' => substr($exception->getMessage(), 0, 1000),
                'failed_at' => now(),
            ]);

            if ($exception instanceof LegacyConversionGuardException) {
                throw $exception;
            }

            throw new LegacyConversionGuardException(
                'Legacy election archive preservation failed and rolled back cleanly: '.$exception->getMessage(),
            );
        }

        return new LegacyElectionArchivePreservationResult(
            run: $run,
            batch: $batch,
            manifest: $manifest,
            preservedCount: $preservedCount,
            reusedCount: $reusedCount,
            absentRosterCount: $absentRosterCount,
            unresolvedCandidateCount: $unresolvedCandidateCount,
            repeatedGroupCount: $repeatedGroupCount,
            sealedBallotCount: $sealedBallotCount,
        );
    }

    /**
     * @return array{
     *     action: LegacyElectionArchiveRunAction,
     *     unresolvedCandidateCount: int,
     *     repeatedGroupCount: int,
     *     sealedBallotCount: int
     * }
     */
    private function preserveSingleElection(
        string $connectionName,
        string $lockKey,
        LegacyImportBatch $batch,
        LegacyConversionRun $run,
        ValidatedElectionArchiveManifest $manifest,
        ValidatedElectionArchiveEntry $entry,
    ): array {
        $evidenceFingerprint = $this->computeElectionFingerprint($manifest, $entry);
        $storedFilesThisUnit = [];

        try {
            return DB::connection($connectionName)->transaction(function () use (
                $connectionName,
                $lockKey,
                $batch,
                $run,
                $manifest,
                $entry,
                $evidenceFingerprint,
                &$storedFilesThisUnit,
            ): array {
                DB::connection($connectionName)->statement('SELECT pg_advisory_xact_lock(hashtext(?))', [$lockKey]);

                $existing = LegacyElectionArchive::on($connectionName)
                    ->where('source_dataset_id', $batch->dataset_id)
                    ->where('stable_election_key', $entry->stableElectionKey)
                    ->lockForUpdate()
                    ->first();

                if ($existing instanceof LegacyElectionArchive && $existing->evidence_fingerprint === $evidenceFingerprint) {
                    $allSealedFilesValid = true;
                    $existingBallots = $existing->ballotEvidences()->get();

                    foreach ($existingBallots as $ballot) {
                        if (! $this->archiveStorage->verifySealedBallotEvidence(
                            $ballot->sealed_evidence_disk,
                            $ballot->sealed_evidence_storage_key,
                            $ballot->sealed_evidence_sha256,
                        )) {
                            $allSealedFilesValid = false;
                            break;
                        }
                    }

                    if ($allSealedFilesValid) {
                        $existing->update([
                            'last_conversion_run_id' => $run->id,
                        ]);

                        LegacyElectionArchiveRunItem::on($connectionName)->create([
                            'conversion_run_id' => $run->id,
                            'election_archive_id' => $existing->id,
                            'stable_election_key' => $entry->stableElectionKey,
                            'run_action' => LegacyElectionArchiveRunAction::Reused,
                            'roster_disposition' => $existing->roster_disposition,
                            'candidate_count' => $existing->recorded_candidate_count,
                            'unresolved_candidate_count' => $existing->unresolved_candidate_count,
                            'ballot_evidence_count' => $existing->recorded_ballot_count,
                            'repeated_group_count' => $existing->repeated_group_count,
                            'summary_message' => sprintf(
                                'Reused unchanged restricted election archive "%s" (%d).',
                                $entry->stableElectionKey,
                                $entry->electionYear,
                            ),
                            'processed_at' => now(),
                        ]);

                        return [
                            'action' => LegacyElectionArchiveRunAction::Reused,
                            'unresolvedCandidateCount' => $existing->unresolved_candidate_count,
                            'repeatedGroupCount' => $existing->repeated_group_count,
                            'sealedBallotCount' => $existing->recorded_ballot_count,
                        ];
                    }
                }

                if ($existing instanceof LegacyElectionArchive) {
                    throw new LegacyConversionGuardException(
                        sprintf(
                            'Legacy election archive preservation refused: stable election "%s" already exists with a different evidence fingerprint.',
                            $entry->stableElectionKey,
                        ),
                    );
                }

                $computed = $this->analyzeElectionEvidence($entry);

                $archive = LegacyElectionArchive::on($connectionName)->create([
                    'batch_id' => $batch->id,
                    'last_conversion_run_id' => $run->id,
                    'stable_election_key' => $entry->stableElectionKey,
                    'source_dataset_id' => $batch->dataset_id,
                    'source_version' => $manifest->sourceVersion,
                    'source_election_ref' => $entry->sourceElectionRef,
                    'manifest_sha256' => $manifest->manifestSha256,
                    'election_year' => $entry->electionYear,
                    'title' => $entry->title,
                    'source_platform_label' => $manifest->sourcePlatformLabel,
                    'is_synthetic' => true,
                    'roster_disposition' => $entry->rosterDisposition,
                    'roster_absent_reason' => $entry->rosterAbsentReason,
                    'roster_entry_count' => $entry->rosterDisposition === LegacyElectionRosterDisposition::Absent
                        ? 0
                        : count($entry->roster),
                    'uses_current_roster_substitution' => false,
                    'converts_participation_to_eligibility' => false,
                    'certification_inferred' => false,
                    'named_ballot_access_restricted' => true,
                    'custody_status' => LegacyElectionCustodyStatus::RestrictedCustody,
                    'authority_gates' => self::AUTHORITY_GATES,
                    'recorded_candidate_count' => count($entry->candidates) + count($computed['unresolvedCandidateIds']),
                    'unresolved_candidate_count' => count($computed['unresolvedCandidateIds']),
                    'recorded_ballot_count' => count($entry->ballots),
                    'repeated_choice_ballot_count' => $computed['repeatedChoiceBallotCount'],
                    'repeated_group_count' => count($computed['repeatedGroups']),
                    'total_recorded_selections' => $computed['totalSelections'],
                    'recorded_result_summary' => $entry->recordedResultSummary,
                    'evidence_fingerprint' => $evidenceFingerprint,
                    'preserved_at' => now(),
                ]);

                $candidateIdMap = [];

                foreach ($entry->candidates as $candidate) {
                    $model = LegacyElectionArchiveCandidate::on($connectionName)->create([
                        'election_archive_id' => $archive->id,
                        'legacy_candidate_id' => $candidate['legacy_candidate_id'],
                        'legacy_position_code' => $candidate['legacy_position_code'],
                        'legacy_position_title' => $candidate['legacy_position_title'],
                        'candidate_name' => $candidate['candidate_name'],
                        'is_unresolved' => false,
                        'unresolved_reason' => null,
                        'matched_member_legacy_ref' => $candidate['matched_member_legacy_ref'],
                        'preserved_metadata' => [
                            'sourceElectionRef' => $entry->sourceElectionRef,
                            'stableElectionKey' => $entry->stableElectionKey,
                        ],
                    ]);

                    $candidateIdMap[$candidate['legacy_candidate_id']] = $model;
                }

                foreach ($computed['unresolvedCandidateIds'] as $unresolvedId) {
                    $model = LegacyElectionArchiveCandidate::on($connectionName)->create([
                        'election_archive_id' => $archive->id,
                        'legacy_candidate_id' => $unresolvedId,
                        'legacy_position_code' => null,
                        'legacy_position_title' => null,
                        'candidate_name' => null,
                        'is_unresolved' => true,
                        'unresolved_reason' => sprintf(
                            'Legacy candidate ID "%s" was referenced in historical tallies or ballots for %s without a matching candidate roster entry.',
                            $unresolvedId,
                            $entry->stableElectionKey,
                        ),
                        'matched_member_legacy_ref' => null,
                        'preserved_metadata' => [
                            'sourceElectionRef' => $entry->sourceElectionRef,
                            'preservedVerbatim' => true,
                        ],
                    ]);

                    $candidateIdMap[$unresolvedId] = $model;
                }

                if ($entry->rosterDisposition === LegacyElectionRosterDisposition::Preserved) {
                    foreach ($entry->roster as $rosterRow) {
                        $entryFingerprint = hash('sha256', json_encode([
                            'stable_election_key' => $entry->stableElectionKey,
                            'legacy_roster_id' => $rosterRow['legacy_roster_id'],
                            'legacy_member_ref' => $rosterRow['legacy_member_ref'],
                            'historical_standing_label' => $rosterRow['historical_standing_label'],
                            'participated' => $rosterRow['participated'],
                        ], JSON_THROW_ON_ERROR));

                        LegacyElectionArchiveRosterEntry::on($connectionName)->create([
                            'election_archive_id' => $archive->id,
                            'legacy_roster_id' => $rosterRow['legacy_roster_id'],
                            'legacy_member_ref' => $rosterRow['legacy_member_ref'],
                            'historical_standing_label' => $rosterRow['historical_standing_label'],
                            'participated_flag' => $rosterRow['participated'],
                            'entry_fingerprint' => $entryFingerprint,
                            'preserved_metadata' => [
                                'convertsToCurrentEligibility' => false,
                                'sourceElectionRef' => $entry->sourceElectionRef,
                            ],
                        ]);
                    }
                }

                foreach ($computed['candidateTallies'] as $legacyCandidateId => $tally) {
                    $candidateModel = $candidateIdMap[$legacyCandidateId] ?? null;
                    $isUnresolved = $candidateModel instanceof LegacyElectionArchiveCandidate && $candidateModel->is_unresolved;
                    $label = $isUnresolved
                        ? sprintf('Unresolved Candidate #%s', $legacyCandidateId)
                        : ($candidateModel instanceof LegacyElectionArchiveCandidate && $candidateModel->candidate_name !== null
                            ? $candidateModel->candidate_name
                            : sprintf('Candidate #%s', $legacyCandidateId));

                    LegacyElectionArchiveCount::on($connectionName)->create([
                        'election_archive_id' => $archive->id,
                        'count_scope' => LegacyElectionCountScope::CandidateTally,
                        'legacy_group_key' => 'candidate:'.$legacyCandidateId,
                        'legacy_candidate_id' => $legacyCandidateId,
                        'archive_candidate_id' => $candidateModel?->id,
                        'is_unresolved_candidate' => $isUnresolved,
                        'legacy_position_code' => $candidateModel?->legacy_position_code,
                        'group_label' => $label,
                        'recorded_count' => $tally['selectionCount'],
                        'ballot_occurrences_count' => $tally['ballotOccurrences'],
                        'repeated_member_ids' => null,
                        'recorded_source_status' => $isUnresolved ? 'unresolved_candidate_tally' : 'aggregate_ballot_tally',
                        'is_inferred_winner' => false,
                        'preserved_metadata' => [
                            'stableElectionKey' => $entry->stableElectionKey,
                            'basis' => 'sealed_ballot_aggregate',
                        ],
                    ]);
                }

                foreach ($computed['repeatedGroups'] as $group) {
                    $candidateModel = $group['legacyCandidateId'] !== null
                        ? ($candidateIdMap[$group['legacyCandidateId']] ?? null)
                        : null;

                    LegacyElectionArchiveCount::on($connectionName)->create([
                        'election_archive_id' => $archive->id,
                        'count_scope' => LegacyElectionCountScope::RepeatedGroup,
                        'legacy_group_key' => $group['groupKey'],
                        'legacy_candidate_id' => $group['legacyCandidateId'],
                        'archive_candidate_id' => $candidateModel?->id,
                        'is_unresolved_candidate' => $candidateModel instanceof LegacyElectionArchiveCandidate && $candidateModel->is_unresolved,
                        'legacy_position_code' => $candidateModel?->legacy_position_code,
                        'group_label' => $group['groupLabel'],
                        'recorded_count' => $group['recordedCount'],
                        'ballot_occurrences_count' => $group['ballotOccurrencesCount'],
                        'repeated_member_ids' => $group['repeatedMemberIds'],
                        'recorded_source_status' => $group['sourceStatus'],
                        'is_inferred_winner' => false,
                        'preserved_metadata' => [
                            'stableElectionKey' => $entry->stableElectionKey,
                            'preservedVerbatim' => true,
                        ],
                    ]);
                }

                foreach ($entry->recordedResults as $resultRow) {
                    $legacyCandidateId = $resultRow['legacy_candidate_id'];
                    $candidateModel = $legacyCandidateId !== null ? ($candidateIdMap[$legacyCandidateId] ?? null) : null;
                    $isUnresolved = $legacyCandidateId !== null
                        && ($candidateModel === null || $candidateModel->is_unresolved);

                    LegacyElectionArchiveCount::on($connectionName)->create([
                        'election_archive_id' => $archive->id,
                        'count_scope' => LegacyElectionCountScope::RecordedResult,
                        'legacy_group_key' => 'result:'.$resultRow['result_key'],
                        'legacy_candidate_id' => $legacyCandidateId,
                        'archive_candidate_id' => $candidateModel?->id,
                        'is_unresolved_candidate' => $isUnresolved,
                        'legacy_position_code' => $resultRow['legacy_position_code'],
                        'group_label' => $resultRow['label'],
                        'recorded_count' => $resultRow['recorded_count'],
                        'ballot_occurrences_count' => 0,
                        'repeated_member_ids' => null,
                        'recorded_source_status' => $resultRow['recorded_source_status'] ?? 'recorded_legacy_result_only',
                        'is_inferred_winner' => false,
                        'preserved_metadata' => [
                            'stableElectionKey' => $entry->stableElectionKey,
                            'inferredCertification' => false,
                        ],
                    ]);
                }

                foreach ($entry->ballots as $ballotRow) {
                    $selections = $ballotRow['selected_candidate_ids'];
                    $selectionCounts = array_count_values($selections);
                    $repeatedIds = [];
                    $unresolvedIds = [];

                    foreach ($selectionCounts as $candidateId => $occurrences) {
                        $candidateIdString = (string) $candidateId;

                        if ($occurrences > 1) {
                            $repeatedIds[] = $candidateIdString;
                        }

                        if (! isset($computed['knownCandidateSet'][$candidateIdString])) {
                            $unresolvedIds[] = $candidateIdString;
                        }
                    }

                    sort($repeatedIds);
                    sort($unresolvedIds);

                    $voterRefDigest = $ballotRow['legacy_voter_ref'] !== null
                        ? hash('sha256', $entry->stableElectionKey.'|'.$ballotRow['legacy_voter_ref'])
                        : null;

                    $sealedPayload = [
                        'custody_scope' => 'restricted_ballot_vault',
                        'authority_gates' => self::AUTHORITY_GATES,
                        'named_voter_redacted' => true,
                        'dataset_id' => $batch->dataset_id,
                        'stable_election_key' => $entry->stableElectionKey,
                        'election_year' => $entry->electionYear,
                        'legacy_ballot_id' => $ballotRow['legacy_ballot_id'],
                        'source_cast_at_raw' => $ballotRow['source_cast_at_raw'],
                        'voter_ref_digest_sha256' => $voterRefDigest,
                        'selected_candidate_ids' => $selections,
                        'repeated_candidate_ids' => $repeatedIds,
                        'unresolved_candidate_ids' => $unresolvedIds,
                    ];

                    $stored = $this->archiveStorage->storeSealedBallotEvidence(
                        datasetId: $batch->dataset_id,
                        stableElectionKey: $entry->stableElectionKey,
                        legacyBallotId: $ballotRow['legacy_ballot_id'],
                        sealedPayload: $sealedPayload,
                    );

                    $storedFilesThisUnit[] = [
                        'disk' => $stored['disk'],
                        'storage_key' => $stored['storage_key'],
                    ];

                    $ballotFingerprint = hash('sha256', json_encode([
                        'stable_election_key' => $entry->stableElectionKey,
                        'legacy_ballot_id' => $ballotRow['legacy_ballot_id'],
                        'sealed_evidence_sha256' => $stored['sha256'],
                    ], JSON_THROW_ON_ERROR));

                    LegacyElectionArchiveBallotEvidence::on($connectionName)->create([
                        'election_archive_id' => $archive->id,
                        'legacy_ballot_id' => $ballotRow['legacy_ballot_id'],
                        'custody_scope' => 'restricted_ballot_vault',
                        'named_voter_redacted' => true,
                        'has_repeated_choices' => $repeatedIds !== [],
                        'has_unresolved_candidates' => $unresolvedIds !== [],
                        'selection_count' => count($selections),
                        'distinct_candidate_count' => count($selectionCounts),
                        'repeated_candidate_ids' => $repeatedIds,
                        'unresolved_candidate_ids' => $unresolvedIds,
                        'source_cast_at_raw' => $ballotRow['source_cast_at_raw'],
                        'sealed_evidence_disk' => $stored['disk'],
                        'sealed_evidence_storage_key' => $stored['storage_key'],
                        'sealed_evidence_sha256' => $stored['sha256'],
                        'sealed_evidence_size_bytes' => $stored['size_bytes'],
                        'evidence_fingerprint' => $ballotFingerprint,
                    ]);
                }

                LegacyElectionArchiveRunItem::on($connectionName)->create([
                    'conversion_run_id' => $run->id,
                    'election_archive_id' => $archive->id,
                    'stable_election_key' => $entry->stableElectionKey,
                    'run_action' => LegacyElectionArchiveRunAction::Preserved,
                    'roster_disposition' => $archive->roster_disposition,
                    'candidate_count' => $archive->recorded_candidate_count,
                    'unresolved_candidate_count' => $archive->unresolved_candidate_count,
                    'ballot_evidence_count' => $archive->recorded_ballot_count,
                    'repeated_group_count' => $archive->repeated_group_count,
                    'summary_message' => sprintf(
                        'Preserved election archive "%s" (%d, roster=%s, unresolved_candidates=%d, repeated_groups=%d, sealed_ballots=%d).',
                        $entry->stableElectionKey,
                        $entry->electionYear,
                        $archive->roster_disposition->value,
                        $archive->unresolved_candidate_count,
                        $archive->repeated_group_count,
                        $archive->recorded_ballot_count,
                    ),
                    'processed_at' => now(),
                ]);

                return [
                    'action' => LegacyElectionArchiveRunAction::Preserved,
                    'unresolvedCandidateCount' => $archive->unresolved_candidate_count,
                    'repeatedGroupCount' => $archive->repeated_group_count,
                    'sealedBallotCount' => $archive->recorded_ballot_count,
                ];
            });
        } catch (Throwable $exception) {
            $this->archiveStorage->cleanupStoredFiles($storedFilesThisUnit);

            throw $exception;
        }
    }

    /**
     * @return array{
     *     knownCandidateSet: array<string, true>,
     *     unresolvedCandidateIds: list<string>,
     *     candidateTallies: array<string, array{selectionCount: int, ballotOccurrences: int}>,
     *     repeatedChoiceBallotCount: int,
     *     totalSelections: int,
     *     repeatedGroups: list<array{
     *         groupKey: string,
     *         legacyCandidateId: string|null,
     *         groupLabel: string,
     *         recordedCount: int,
     *         ballotOccurrencesCount: int,
     *         repeatedMemberIds: list<string>,
     *         sourceStatus: string
     *     }>
     * }
     */
    private function analyzeElectionEvidence(ValidatedElectionArchiveEntry $entry): array
    {
        $knownCandidateSet = [];
        $candidateTallies = [];

        foreach ($entry->candidates as $candidate) {
            $knownCandidateSet[$candidate['legacy_candidate_id']] = true;
            $candidateTallies[$candidate['legacy_candidate_id']] = [
                'selectionCount' => 0,
                'ballotOccurrences' => 0,
            ];
        }

        $unresolvedSet = [];
        $repeatedChoiceBallotCount = 0;
        $totalSelections = 0;
        $detectedRepeats = [];

        foreach ($entry->ballots as $ballot) {
            $selections = $ballot['selected_candidate_ids'];
            $totalSelections += count($selections);
            $countsOnBallot = array_count_values($selections);
            $ballotHadRepeat = false;

            foreach ($countsOnBallot as $candidateId => $occurrences) {
                $candidateIdString = (string) $candidateId;

                if (! isset($knownCandidateSet[$candidateIdString])) {
                    $unresolvedSet[$candidateIdString] = true;
                }

                if (! isset($candidateTallies[$candidateIdString])) {
                    $candidateTallies[$candidateIdString] = [
                        'selectionCount' => 0,
                        'ballotOccurrences' => 0,
                    ];
                }

                $candidateTallies[$candidateIdString]['selectionCount'] += $occurrences;
                $candidateTallies[$candidateIdString]['ballotOccurrences']++;

                if ($occurrences > 1) {
                    $ballotHadRepeat = true;
                    $repeatKey = sprintf('repeat:candidate:%s:x%d', $candidateIdString, $occurrences);

                    if (! isset($detectedRepeats[$repeatKey])) {
                        $detectedRepeats[$repeatKey] = [
                            'groupKey' => $repeatKey,
                            'legacyCandidateId' => $candidateIdString,
                            'groupLabel' => sprintf(
                                'Repeated choice: Candidate #%s (%dx on a single ballot)',
                                $candidateIdString,
                                $occurrences,
                            ),
                            'recordedCount' => 0,
                            'ballotOccurrencesCount' => 0,
                            'repeatedMemberIds' => array_fill(0, $occurrences, $candidateIdString),
                            'sourceStatus' => 'detected_ballot_repeat',
                        ];
                    }

                    $detectedRepeats[$repeatKey]['recordedCount'] += $occurrences;
                    $detectedRepeats[$repeatKey]['ballotOccurrencesCount']++;
                }
            }

            if ($ballotHadRepeat) {
                $repeatedChoiceBallotCount++;
            }
        }

        foreach ($entry->recordedResults as $result) {
            $candidateId = $result['legacy_candidate_id'];

            if ($candidateId !== null && ! isset($knownCandidateSet[$candidateId])) {
                $unresolvedSet[$candidateId] = true;
            }
        }

        $repeatedGroups = [];
        $seenGroupKeys = [];

        foreach ($entry->recordedRepeatedGroups as $recordedGroup) {
            $seenGroupKeys[$recordedGroup['group_key']] = true;
            $repeatedGroups[] = [
                'groupKey' => $recordedGroup['group_key'],
                'legacyCandidateId' => null,
                'groupLabel' => $recordedGroup['group_label'],
                'recordedCount' => $recordedGroup['recorded_count'],
                'ballotOccurrencesCount' => $recordedGroup['ballot_occurrences_count'],
                'repeatedMemberIds' => $recordedGroup['repeated_member_ids'],
                'sourceStatus' => 'recorded_source_repeated_group',
            ];
        }

        ksort($detectedRepeats);

        foreach ($detectedRepeats as $groupKey => $group) {
            if (isset($seenGroupKeys[$groupKey])) {
                continue;
            }

            $repeatedGroups[] = $group;
        }

        $unresolvedCandidateIds = array_keys($unresolvedSet);
        sort($unresolvedCandidateIds);
        ksort($candidateTallies);

        return [
            'knownCandidateSet' => $knownCandidateSet,
            'unresolvedCandidateIds' => $unresolvedCandidateIds,
            'candidateTallies' => $candidateTallies,
            'repeatedChoiceBallotCount' => $repeatedChoiceBallotCount,
            'totalSelections' => $totalSelections,
            'repeatedGroups' => $repeatedGroups,
        ];
    }

    private function computeElectionFingerprint(
        ValidatedElectionArchiveManifest $manifest,
        ValidatedElectionArchiveEntry $entry,
    ): string {
        $canonical = [
            'dataset_id' => $manifest->datasetId,
            'source_version' => $manifest->sourceVersion,
            'source_platform_label' => $manifest->sourcePlatformLabel,
            'stable_election_key' => $entry->stableElectionKey,
            'source_election_ref' => $entry->sourceElectionRef,
            'election_year' => $entry->electionYear,
            'title' => $entry->title,
            'roster_disposition' => $entry->rosterDisposition->value,
            'roster_absent_reason' => $entry->rosterAbsentReason,
            'roster' => $entry->roster,
            'candidates' => $entry->candidates,
            'ballots' => array_map(
                static fn (array $ballot): array => [
                    'legacy_ballot_id' => $ballot['legacy_ballot_id'],
                    'source_cast_at_raw' => $ballot['source_cast_at_raw'],
                    'voter_ref_digest' => $ballot['legacy_voter_ref'] !== null
                        ? hash('sha256', $entry->stableElectionKey.'|'.$ballot['legacy_voter_ref'])
                        : null,
                    'selected_candidate_ids' => $ballot['selected_candidate_ids'],
                ],
                $entry->ballots,
            ),
            'recorded_repeated_groups' => $entry->recordedRepeatedGroups,
            'recorded_results' => $entry->recordedResults,
            'recorded_result_summary' => $entry->recordedResultSummary,
        ];

        return hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR));
    }

    /**
     * @return array{
     *     connectionName: string,
     *     batch: LegacyImportBatch,
     *     operator: User,
     *     authorizationReference: string,
     *     mappingVersion: string
     * }
     */
    private function validateAuthorization(
        bool $syntheticFlag,
        ?int $batchId,
        ?string $operatorIdentifier,
        ?string $authorizationReference,
        ?string $mappingVersion,
        ?string $expectedSha256,
        ?string $connection,
    ): array {
        if (! $syntheticFlag) {
            throw new LegacyConversionGuardException(
                'Legacy election archive preservation refused: restricted to approved synthetic rehearsal datasets and requires --synthetic (GATE-01/GATE-06 hold).',
            );
        }

        $connectionName = $this->databaseTargetGuard->assertSafeForSyntheticLegacyStaging(
            connection: $connection,
            exceptionClass: LegacyConversionGuardException::class,
        );

        $normalizedAuthRef = $authorizationReference !== null ? trim($authorizationReference) : '';

        if ($normalizedAuthRef === '' || strlen($normalizedAuthRef) > 128) {
            throw new LegacyConversionGuardException(
                'Legacy election archive preservation refused: a non-blank --authorization-ref (up to 128 characters) is required.',
            );
        }

        $operator = $this->resolveOperator($connectionName, $operatorIdentifier);

        if (! Gate::forUser($operator)->allows('preserve', LegacyElectionArchive::class)) {
            throw new LegacyConversionGuardException(
                sprintf(
                    'Legacy election archive preservation refused: operator "%s" lacks activated ballot archive preservation custody authority.',
                    $operator->email,
                ),
            );
        }

        if ($batchId === null || $batchId <= 0) {
            throw new LegacyConversionGuardException(
                'Legacy election archive preservation refused: a valid staged --batch=<id> is required.',
            );
        }

        $batch = LegacyImportBatch::on($connectionName)->find($batchId);

        if (! $batch instanceof LegacyImportBatch) {
            throw new LegacyConversionGuardException(
                sprintf('Legacy election archive preservation refused: staged batch #%d does not exist.', $batchId),
            );
        }

        if (! $batch->is_synthetic) {
            throw new LegacyConversionGuardException(
                sprintf(
                    'Legacy election archive preservation refused: batch #%d (%s) is non-synthetic; GATE-01/GATE-06 custody authorization remains unsigned.',
                    $batch->id,
                    $batch->dataset_id,
                ),
            );
        }

        if ($batch->status !== LegacyImportBatchStatus::Staged || $batch->staged_at === null) {
            throw new LegacyConversionGuardException(
                sprintf(
                    'Legacy election archive preservation refused: batch #%d has status "%s" and is not cleanly staged.',
                    $batch->id,
                    $batch->status->value,
                ),
            );
        }

        if ($expectedSha256 !== null && trim($expectedSha256) !== '') {
            $normalizedSha = strtolower(trim($expectedSha256));

            if ($normalizedSha !== strtolower($batch->source_sha256)) {
                throw new LegacyConversionGuardException(
                    sprintf(
                        'Legacy election archive preservation refused: batch #%d source SHA-256 mismatch.',
                        $batch->id,
                    ),
                );
            }
        }

        $report = $this->reportBuilder->buildForBatch($batch);

        if (! $report['stagingCompleteness']['isComplete'] || ! $report['stagingCompleteness']['allMonetaryTotalsMatch']) {
            throw new LegacyConversionGuardException(
                sprintf(
                    'Legacy election archive preservation refused: batch #%d does not have 100%% staging completeness.',
                    $batch->id,
                ),
            );
        }

        $effectiveMappingVersion = ($mappingVersion !== null && trim($mappingVersion) !== '')
            ? trim($mappingVersion)
            : self::DEFAULT_MAPPING_VERSION;

        if (! in_array($effectiveMappingVersion, self::SUPPORTED_MAPPING_VERSIONS, true)) {
            throw new LegacyConversionGuardException(
                sprintf(
                    'Legacy election archive preservation refused: unsupported mapping version "%s".',
                    $effectiveMappingVersion,
                ),
            );
        }

        return [
            'connectionName' => $connectionName,
            'batch' => $batch,
            'operator' => $operator,
            'authorizationReference' => $normalizedAuthRef,
            'mappingVersion' => $effectiveMappingVersion,
        ];
    }

    private function resolveOperator(string $connectionName, ?string $operatorIdentifier): User
    {
        $normalized = $operatorIdentifier !== null ? trim($operatorIdentifier) : '';

        if ($normalized === '') {
            throw new LegacyConversionGuardException(
                'Legacy election archive preservation refused: an authorized --operator email or user ID is required.',
            );
        }

        $operator = ctype_digit($normalized)
            ? User::on($connectionName)->find((int) $normalized)
            : User::on($connectionName)->whereRaw('LOWER(email) = ?', [strtolower($normalized)])->first();

        if (! $operator instanceof User) {
            throw new LegacyConversionGuardException(
                sprintf('Legacy election archive preservation refused: operator "%s" was not found.', $normalized),
            );
        }

        return $operator;
    }

    private function isActiveRunConstraintViolation(QueryException $exception): bool
    {
        $sqlState = $exception->errorInfo[0] ?? $exception->getCode();

        return (string) $sqlState === '23505'
            && str_contains($exception->getMessage(), 'legacy_conversion_runs_active_scope_unique');
    }
}
