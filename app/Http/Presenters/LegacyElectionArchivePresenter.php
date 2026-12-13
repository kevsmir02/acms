<?php

namespace App\Http\Presenters;

use App\Enums\LegacyElectionCountScope;
use App\Enums\LegacyElectionRosterDisposition;
use App\Models\LegacyElectionArchive;
use App\Models\LegacyElectionArchiveBallotEvidence;
use App\Models\LegacyElectionArchiveCandidate;
use App\Models\LegacyElectionArchiveCount;
use App\Models\LegacyElectionArchiveRosterEntry;
use App\Models\LegacyElectionArchiveRunItem;
use Illuminate\Support\Collection;

class LegacyElectionArchivePresenter
{
    /**
     * @param  Collection<int, LegacyElectionArchive>  $archives
     * @param  list<int>  $availableYears
     * @param  array{
     *     totalArchives: int,
     *     preservedRosterCount: int,
     *     absentRosterCount: int,
     *     unresolvedCandidateCount: int,
     *     repeatedGroupCount: int,
     *     sealedBallotCount: int
     * }  $summary
     * @param  array{search: string, year: string, roster_disposition: string}  $filters
     * @return array<string, mixed>
     */
    public static function indexPage(
        Collection $archives,
        array $availableYears,
        array $summary,
        array $filters,
    ): array {
        return [
            'archives' => $archives
                ->map(static fn (LegacyElectionArchive $archive): array => self::summaryRow($archive))
                ->values()
                ->all(),
            'summary' => $summary,
            'filters' => $filters,
            'filterOptions' => [
                'years' => array_map(
                    static fn (int $year): array => [
                        'value' => (string) $year,
                        'label' => (string) $year,
                    ],
                    $availableYears,
                ),
                'rosterDispositions' => array_map(
                    static fn (LegacyElectionRosterDisposition $disposition): array => [
                        'value' => $disposition->value,
                        'label' => $disposition->label(),
                    ],
                    LegacyElectionRosterDisposition::cases(),
                ),
            ],
            'custodyHolds' => self::custodyHolds(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function showPage(LegacyElectionArchive $archive): array
    {
        $counts = $archive->counts;

        $candidateTallies = $counts
            ->filter(static fn (LegacyElectionArchiveCount $row): bool => $row->count_scope === LegacyElectionCountScope::CandidateTally)
            ->map(static fn (LegacyElectionArchiveCount $row): array => self::countRow($row))
            ->values()
            ->all();

        $repeatedGroups = $counts
            ->filter(static fn (LegacyElectionArchiveCount $row): bool => $row->count_scope === LegacyElectionCountScope::RepeatedGroup)
            ->map(static fn (LegacyElectionArchiveCount $row): array => self::countRow($row))
            ->values()
            ->all();

        $recordedResults = $counts
            ->filter(static fn (LegacyElectionArchiveCount $row): bool => $row->count_scope === LegacyElectionCountScope::RecordedResult)
            ->map(static fn (LegacyElectionArchiveCount $row): array => self::countRow($row))
            ->values()
            ->all();

        $rosterSummary = self::rosterSummary($archive);
        $ballotVaultSummary = self::ballotVaultSummary($archive);

        return [
            'archive' => self::detailRecord($archive),
            'rosterSummary' => $rosterSummary,
            'candidates' => $archive->candidates
                ->map(static fn (LegacyElectionArchiveCandidate $candidate): array => [
                    'id' => (string) $candidate->id,
                    'legacyCandidateId' => $candidate->legacy_candidate_id,
                    'legacyPositionCode' => $candidate->legacy_position_code,
                    'legacyPositionTitle' => $candidate->legacy_position_title,
                    'candidateName' => $candidate->candidate_name,
                    'isUnresolved' => $candidate->is_unresolved,
                    'unresolvedReason' => $candidate->unresolved_reason,
                    'matchedMemberLegacyRef' => $candidate->matched_member_legacy_ref,
                ])
                ->values()
                ->all(),
            'candidateTallies' => $candidateTallies,
            'repeatedGroups' => $repeatedGroups,
            'recordedResults' => $recordedResults,
            'ballotVaultSummary' => $ballotVaultSummary,
            'runHistory' => $archive->runItems
                ->map(static fn (LegacyElectionArchiveRunItem $item): array => [
                    'id' => (string) $item->id,
                    'conversionRunId' => (string) $item->conversion_run_id,
                    'runAction' => $item->run_action->value,
                    'runActionLabel' => $item->run_action->label(),
                    'rosterDisposition' => $item->roster_disposition->value,
                    'summaryMessage' => $item->summary_message,
                    'processedAt' => $item->processed_at->toIso8601String(),
                ])
                ->values()
                ->all(),
            'custodyHolds' => self::custodyHolds(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function custodyDossier(LegacyElectionArchive $archive): array
    {
        $page = self::showPage($archive);

        return [
            'dossierSchema' => 'acms.election_archive.aggregate_custody_dossier.v1',
            'generatedAtUtc' => now()->toIso8601String(),
            'archive' => $page['archive'],
            'rosterSummary' => $page['rosterSummary'],
            'candidates' => $page['candidates'],
            'candidateTallies' => $page['candidateTallies'],
            'repeatedGroups' => $page['repeatedGroups'],
            'recordedResults' => $page['recordedResults'],
            'ballotVaultSummary' => $page['ballotVaultSummary'],
            'custodyHolds' => $page['custodyHolds'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function summaryRow(LegacyElectionArchive $archive): array
    {
        return [
            'id' => (string) $archive->id,
            'stableElectionKey' => $archive->stable_election_key,
            'sourceElectionRef' => $archive->source_election_ref,
            'sourceDatasetId' => $archive->source_dataset_id,
            'electionYear' => $archive->election_year,
            'title' => $archive->title,
            'sourcePlatformLabel' => $archive->source_platform_label,
            'isSynthetic' => $archive->is_synthetic,
            'rosterDisposition' => $archive->roster_disposition->value,
            'rosterDispositionLabel' => $archive->roster_disposition->label(),
            'rosterEntryCount' => $archive->roster_entry_count,
            'recordedCandidateCount' => $archive->recorded_candidate_count,
            'unresolvedCandidateCount' => $archive->unresolved_candidate_count,
            'recordedBallotCount' => $archive->recorded_ballot_count,
            'repeatedChoiceBallotCount' => $archive->repeated_choice_ballot_count,
            'repeatedGroupCount' => $archive->repeated_group_count,
            'custodyStatus' => $archive->custody_status->value,
            'custodyStatusLabel' => $archive->custody_status->label(),
            'certificationInferred' => $archive->certification_inferred,
            'usesCurrentRosterSubstitution' => $archive->uses_current_roster_substitution,
            'preservedAt' => $archive->preserved_at->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function detailRecord(LegacyElectionArchive $archive): array
    {
        return [
            ...self::summaryRow($archive),
            'batchId' => (string) $archive->batch_id,
            'sourceVersion' => $archive->source_version,
            'manifestSha256' => $archive->manifest_sha256,
            'evidenceFingerprint' => $archive->evidence_fingerprint,
            'rosterAbsentReason' => $archive->roster_absent_reason,
            'convertsParticipationToEligibility' => $archive->converts_participation_to_eligibility,
            'namedBallotAccessRestricted' => $archive->named_ballot_access_restricted,
            'totalRecordedSelections' => $archive->total_recorded_selections,
            'authorityGates' => $archive->authority_gates,
            'recordedResultSummary' => $archive->recorded_result_summary,
            'lastRun' => $archive->lastConversionRun === null ? null : [
                'id' => (string) $archive->lastConversionRun->id,
                'mappingVersion' => $archive->lastConversionRun->mapping_version,
                'authorizationReference' => $archive->lastConversionRun->authorization_reference,
                'status' => $archive->lastConversionRun->status->value,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function rosterSummary(LegacyElectionArchive $archive): array
    {
        $entries = $archive->rosterEntries;
        $participatedCount = $entries->where('participated_flag', true)->count();
        $didNotParticipateCount = $entries->where('participated_flag', false)->count();
        $unknownParticipationCount = $entries->whereNull('participated_flag')->count();

        return [
            'disposition' => $archive->roster_disposition->value,
            'dispositionLabel' => $archive->roster_disposition->label(),
            'absentReason' => $archive->roster_absent_reason,
            'totalEntries' => $archive->roster_entry_count,
            'participatedCount' => $participatedCount,
            'didNotParticipateCount' => $didNotParticipateCount,
            'unknownParticipationCount' => $unknownParticipationCount,
            'usesCurrentRosterSubstitution' => $archive->uses_current_roster_substitution,
            'convertsParticipationToEligibility' => $archive->converts_participation_to_eligibility,
            'entries' => $entries
                ->map(static fn (LegacyElectionArchiveRosterEntry $entry): array => [
                    'id' => (string) $entry->id,
                    'legacyRosterId' => $entry->legacy_roster_id,
                    'legacyMemberRef' => $entry->legacy_member_ref,
                    'historicalStandingLabel' => $entry->historical_standing_label,
                    'participatedFlag' => $entry->participated_flag,
                    'entryFingerprint' => $entry->entry_fingerprint,
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function ballotVaultSummary(LegacyElectionArchive $archive): array
    {
        $ballots = $archive->ballotEvidences;
        $vaultDigestSeed = $ballots
            ->map(static fn (LegacyElectionArchiveBallotEvidence $ballot): string => $ballot->legacy_ballot_id.':'.$ballot->sealed_evidence_sha256)
            ->values()
            ->all();

        return [
            'custodyScope' => 'restricted_ballot_vault',
            'namedVoterRedacted' => true,
            'broadNamedBallotAccessEnabled' => false,
            'sealedBallotCount' => $ballots->count(),
            'repeatedChoiceBallotCount' => $ballots->where('has_repeated_choices', true)->count(),
            'unresolvedCandidateBallotCount' => $ballots->where('has_unresolved_candidates', true)->count(),
            'totalRecordedSelections' => $archive->total_recorded_selections,
            'aggregateVaultDigestSha256' => hash('sha256', json_encode($vaultDigestSeed, JSON_THROW_ON_ERROR)),
            'ballotCustodySeals' => $ballots
                ->map(static fn (LegacyElectionArchiveBallotEvidence $ballot): array => [
                    'legacyBallotId' => $ballot->legacy_ballot_id,
                    'selectionCount' => $ballot->selection_count,
                    'distinctCandidateCount' => $ballot->distinct_candidate_count,
                    'hasRepeatedChoices' => $ballot->has_repeated_choices,
                    'hasUnresolvedCandidates' => $ballot->has_unresolved_candidates,
                    'sourceCastAtRaw' => $ballot->source_cast_at_raw,
                    'sealedEvidenceSha256' => $ballot->sealed_evidence_sha256,
                    'sealedEvidenceSizeBytes' => $ballot->sealed_evidence_size_bytes,
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function countRow(LegacyElectionArchiveCount $row): array
    {
        return [
            'id' => (string) $row->id,
            'countScope' => $row->count_scope->value,
            'legacyGroupKey' => $row->legacy_group_key,
            'legacyCandidateId' => $row->legacy_candidate_id,
            'isUnresolvedCandidate' => $row->is_unresolved_candidate,
            'legacyPositionCode' => $row->legacy_position_code,
            'groupLabel' => $row->group_label,
            'recordedCount' => $row->recorded_count,
            'ballotOccurrencesCount' => $row->ballot_occurrences_count,
            'repeatedMemberIds' => $row->repeated_member_ids ?? [],
            'recordedSourceStatus' => $row->recorded_source_status,
            'isInferredWinner' => $row->is_inferred_winner,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function custodyHolds(): array
    {
        return [
            'gates' => ['GATE-01', 'GATE-06'],
            'canDiscloseNamedBallots' => false,
            'canPromoteToCertifiedResult' => false,
            'canSubstituteCurrentRoster' => false,
            'summary' => 'GATE-01 and GATE-06 govern historical ballot custody and election release boundaries. Authorized custodians may inspect aggregate counts, roster dispositions, unresolved IDs, repeated groups, and vault integrity seals only. Named ballot disclosure, present roster substitution, and inferred certification remain unavailable.',
        ];
    }
}
