<?php

namespace App\Support\Elections;

use App\Enums\ElectionCandidateStatus;
use App\Enums\ElectionCertificationHoldStatus;
use App\Enums\ElectionCertificationHoldType;
use App\Enums\ElectionVoterRollEntryStatus;
use App\Models\CertifiedElectionResult;
use App\Models\Election;
use App\Models\ElectionBallot;
use App\Models\ElectionBallotSelection;
use App\Models\ElectionCertificationHold;
use App\Models\ElectionPosition;
use App\Models\ElectionVoterRollEntry;
use App\Models\ElectionVoterRollVersion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ElectionCertificationSnapshotBuilder
{
    public const string TURNOUT_FORMULA_BASIS = 'Accepted ballots divided by admitted voters on the authoritative frozen Eligible voter roll (provisional synthetic ratio; official formula governed by GATE-01).';

    public function __construct(
        private readonly ElectionReportingMetadataBuilder $metadataBuilder,
        private readonly ElectionTieDetector $tieDetector,
    ) {}

    /**
     * @param  Collection<int, ElectionCertificationHold>  $holds
     * @return array{
     *     turnout_basis_snapshot: array<string, mixed>,
     *     frozen_totals_snapshot: array<string, mixed>,
     *     adjudication_snapshot: array<string, mixed>,
     *     detected_ties: list<array{
     *         position_id: int,
     *         position_title: string,
     *         seat_count: int,
     *         tied_cutoff_vote_count: int,
     *         tied_candidate_ids: list<int>,
     *         tied_candidate_names: list<string>,
     *         is_adjudicated: bool,
     *     }>,
     * }
     */
    public function build(
        Election $election,
        ElectionVoterRollVersion $rollVersion,
        Collection $holds,
    ): array {
        $admittedCount = ElectionVoterRollEntry::query()
            ->where('election_id', $election->id)
            ->where('election_voter_roll_version_id', $rollVersion->id)
            ->where('entry_status', ElectionVoterRollEntryStatus::Admitted->value)
            ->where('grants_roll_eligibility', true)
            ->count();

        $heldUnresolvedCount = ElectionVoterRollEntry::query()
            ->where('election_id', $election->id)
            ->where('election_voter_roll_version_id', $rollVersion->id)
            ->where('entry_status', ElectionVoterRollEntryStatus::HeldUnresolved->value)
            ->count();

        $removedCount = ElectionVoterRollEntry::query()
            ->where('election_id', $election->id)
            ->where('election_voter_roll_version_id', $rollVersion->id)
            ->where('entry_status', ElectionVoterRollEntryStatus::Removed->value)
            ->count();

        $acceptedBallotsCount = ElectionBallot::query()
            ->where('election_id', $election->id)
            ->count();

        $totalSelectionsCastCount = ElectionBallotSelection::query()
            ->where('election_id', $election->id)
            ->count();

        $ballotsWithSelectionsCount = (int) DB::table('election_ballot_selections')
            ->where('election_id', $election->id)
            ->count(DB::raw('DISTINCT election_ballot_id'));

        $abstentionAllowed = $election->ballot_min_selections === 0;
        $abstentionBallotsCount = $abstentionAllowed
            ? max(0, $acceptedBallotsCount - $ballotsWithSelectionsCount)
            : null;

        $turnout = $this->metadataBuilder->percentage($acceptedBallotsCount, $admittedCount);

        /** @var array<int, int> $candidateVoteCounts */
        $candidateVoteCounts = [];
        $candidateRows = DB::table('election_ballot_selections')
            ->selectRaw('election_candidate_id, COUNT(*)::int AS vote_count')
            ->where('election_id', $election->id)
            ->groupBy('election_candidate_id')
            ->get();

        foreach ($candidateRows as $row) {
            $candidateVoteCounts[(int) $row->election_candidate_id] = (int) $row->vote_count;
        }

        /** @var array<int, array{total_selections: int, ballots_marking: int}> $positionStats */
        $positionStats = [];
        $positionStatRows = DB::table('election_ballot_selections')
            ->selectRaw('election_position_id, COUNT(*)::int AS total_selections, COUNT(DISTINCT election_ballot_id)::int AS ballots_marking')
            ->where('election_id', $election->id)
            ->groupBy('election_position_id')
            ->get();

        foreach ($positionStatRows as $row) {
            $positionStats[(int) $row->election_position_id] = [
                'total_selections' => (int) $row->total_selections,
                'ballots_marking' => (int) $row->ballots_marking,
            ];
        }

        $positions = ElectionPosition::query()
            ->where('election_id', $election->id)
            ->with([
                'candidates' => static function ($query): void {
                    $query->select([
                        'id',
                        'election_id',
                        'election_position_id',
                        'display_name',
                        'candidate_code',
                        'status',
                        'sort_order',
                    ])
                        ->orderBy('sort_order')
                        ->orderBy('id');
                },
            ])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $positionsForDetection = [];
        $positionSnapshots = [];

        foreach ($positions as $position) {
            $stats = $positionStats[(int) $position->id] ?? [
                'total_selections' => 0,
                'ballots_marking' => 0,
            ];

            if (! $position->is_active && $stats['total_selections'] === 0) {
                continue;
            }

            $candidateRowsForSnapshot = [];
            $candidateRowsForDetection = [];

            foreach ($position->candidates as $candidate) {
                $voteCount = $candidateVoteCounts[(int) $candidate->id] ?? 0;

                if ($candidate->status !== ElectionCandidateStatus::Active && $voteCount === 0) {
                    continue;
                }

                $share = $this->metadataBuilder->percentage($voteCount, $acceptedBallotsCount);

                $candidateRowsForSnapshot[] = [
                    'candidate_id' => (int) $candidate->id,
                    'display_name' => $candidate->display_name,
                    'candidate_code' => $candidate->candidate_code,
                    'status' => $candidate->status->value,
                    'status_label' => $candidate->status->label(),
                    'vote_count' => $voteCount,
                    'share_of_accepted_ballots_percent' => $share['percent'],
                    'share_of_accepted_ballots_display' => $share['display'],
                ];

                $candidateRowsForDetection[] = [
                    'candidate_id' => (int) $candidate->id,
                    'display_name' => $candidate->display_name,
                    'candidate_code' => $candidate->candidate_code,
                    'status' => $candidate->status->value,
                    'vote_count' => $voteCount,
                ];
            }

            $positionsForDetection[] = [
                'position_id' => (int) $position->id,
                'title' => $position->title,
                'seat_count' => $position->seat_count,
                'is_active' => $position->is_active,
                'candidates' => $candidateRowsForDetection,
            ];

            $positionSnapshots[] = [
                'position_id' => (int) $position->id,
                'title' => $position->title,
                'seat_count' => $position->seat_count,
                'is_active' => $position->is_active,
                'total_selections_count' => $stats['total_selections'],
                'ballots_marking_position_count' => $stats['ballots_marking'],
                'position_abstentions_count' => $abstentionAllowed
                    ? max(0, $acceptedBallotsCount - $stats['ballots_marking'])
                    : null,
                'tie_detected' => false,
                'tied_cutoff_vote_count' => null,
                'candidates' => $candidateRowsForSnapshot,
            ];
        }

        $rawTies = $this->tieDetector->detectSeatBoundaryTies($positionsForDetection);
        $tiesByPositionId = [];
        foreach ($rawTies as $tie) {
            $tiesByPositionId[$tie['position_id']] = $tie;
        }

        $resolvedHolds = $holds
            ->filter(static fn (ElectionCertificationHold $hold): bool => $hold->status === ElectionCertificationHoldStatus::Resolved)
            ->sortBy('id')
            ->values();

        $resolvedTiePositionIds = $resolvedHolds
            ->filter(static fn (ElectionCertificationHold $hold): bool => $hold->hold_type === ElectionCertificationHoldType::UnresolvedTie && $hold->election_position_id !== null)
            ->map(static fn (ElectionCertificationHold $hold): int => (int) $hold->election_position_id)
            ->unique()
            ->values()
            ->all();

        $detectedTies = [];
        foreach ($rawTies as $tie) {
            $detectedTies[] = [
                ...$tie,
                'is_adjudicated' => in_array($tie['position_id'], $resolvedTiePositionIds, true),
            ];
        }

        foreach ($positionSnapshots as $index => $snapshot) {
            $tie = $tiesByPositionId[$snapshot['position_id']] ?? null;
            if ($tie !== null) {
                $positionSnapshots[$index]['tie_detected'] = true;
                $positionSnapshots[$index]['tied_cutoff_vote_count'] = $tie['tied_cutoff_vote_count'];
            }
        }

        $turnoutBasisSnapshot = [
            'accepted_ballots_count' => $acceptedBallotsCount,
            'admitted_denominator_count' => $admittedCount,
            'held_unresolved_excluded_count' => $heldUnresolvedCount,
            'removed_excluded_count' => $removedCount,
            'turnout_percent' => $turnout['percent'],
            'turnout_percent_display' => $turnout['display'],
            'turnout_formula_basis' => self::TURNOUT_FORMULA_BASIS,
            'abstention_allowed' => $abstentionAllowed,
            'abstention_ballots_count' => $abstentionBallotsCount,
            'ballots_with_selections_count' => $ballotsWithSelectionsCount,
            'total_selections_cast_count' => $totalSelectionsCastCount,
            'authoritative_roll_version_id' => (int) $rollVersion->id,
            'authoritative_roll_version_number' => $rollVersion->version_number,
            'authoritative_roll_list_source' => $rollVersion->list_source,
            'authoritative_roll_authority_reference' => $rollVersion->authority_reference,
            'authoritative_roll_frozen_at' => $rollVersion->frozen_at?->utc()->toIso8601String(),
            'voting_opens_at' => $election->voting_opens_at->utc()->toIso8601String(),
            'voting_closes_at' => $election->voting_closes_at->utc()->toIso8601String(),
        ];

        $frozenTotalsSnapshot = [
            'accepted_ballots_count' => $acceptedBallotsCount,
            'ballots_with_selections_count' => $ballotsWithSelectionsCount,
            'total_selections_cast_count' => $totalSelectionsCastCount,
            'abstention_allowed' => $abstentionAllowed,
            'abstention_ballots_count' => $abstentionBallotsCount,
            'positions' => $positionSnapshots,
        ];

        $resolvedHoldSnapshots = $resolvedHolds->map(static fn (ElectionCertificationHold $hold): array => [
            'hold_id' => (int) $hold->id,
            'hold_type' => $hold->hold_type->value,
            'hold_type_label' => $hold->hold_type->label(),
            'position_id' => $hold->election_position_id !== null ? (int) $hold->election_position_id : null,
            'title' => $hold->title,
            'authority_reference' => $hold->authority_reference,
            'adjudication_authority_reference' => $hold->adjudication_authority_reference,
            'adjudication_disposition' => $hold->adjudication_disposition,
            'resolved_at' => $hold->resolved_at?->utc()->toIso8601String(),
        ])->all();

        $adjudicationSnapshot = [
            'external_adjudication_applied' => count($resolvedHoldSnapshots) > 0,
            'resolved_holds' => $resolvedHoldSnapshots,
            'detected_ties' => $detectedTies,
        ];

        return [
            'turnout_basis_snapshot' => $turnoutBasisSnapshot,
            'frozen_totals_snapshot' => $frozenTotalsSnapshot,
            'adjudication_snapshot' => $adjudicationSnapshot,
            'detected_ties' => $detectedTies,
        ];
    }

    /**
     * @param  array<string, mixed>  $turnoutBasisSnapshot
     * @param  array<string, mixed>  $frozenTotalsSnapshot
     * @param  array<string, mixed>  $adjudicationSnapshot
     */
    public function computeHash(
        int $electionId,
        int $versionNumber,
        ?int $supersedesResultId,
        int $authoritativeRollVersionId,
        string $authorityReference,
        ?string $certificationNotes,
        ?string $supersessionAuthorityReference,
        ?string $supersessionReason,
        string $certificationDateLocal,
        array $turnoutBasisSnapshot,
        array $frozenTotalsSnapshot,
        array $adjudicationSnapshot,
    ): string {
        $payload = [
            'election_id' => $electionId,
            'version_number' => $versionNumber,
            'supersedes_result_id' => $supersedesResultId,
            'authoritative_roll_version_id' => $authoritativeRollVersionId,
            'authority_reference' => $authorityReference,
            'certification_notes' => $certificationNotes,
            'supersession_authority_reference' => $supersessionAuthorityReference,
            'supersession_reason' => $supersessionReason,
            'certification_date_local' => $certificationDateLocal,
            'turnout_basis_snapshot' => $turnoutBasisSnapshot,
            'frozen_totals_snapshot' => $frozenTotalsSnapshot,
            'adjudication_snapshot' => $adjudicationSnapshot,
        ];

        $canonical = $this->canonicalize($payload);

        return hash(
            'sha256',
            json_encode($canonical, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        );
    }

    public function verifyIntegrity(CertifiedElectionResult $result): bool
    {
        $expectedHash = $this->computeHash(
            electionId: (int) $result->election_id,
            versionNumber: $result->version_number,
            supersedesResultId: $result->supersedes_result_id !== null ? (int) $result->supersedes_result_id : null,
            authoritativeRollVersionId: (int) $result->authoritative_roll_version_id,
            authorityReference: $result->authority_reference,
            certificationNotes: $result->certification_notes,
            supersessionAuthorityReference: $result->supersession_authority_reference,
            supersessionReason: $result->supersession_reason,
            certificationDateLocal: $result->certification_date_local->toDateString(),
            turnoutBasisSnapshot: $result->turnout_basis_snapshot,
            frozenTotalsSnapshot: $result->frozen_totals_snapshot,
            adjudicationSnapshot: $result->adjudication_snapshot,
        );

        return hash_equals($expectedHash, $result->snapshot_sha256);
    }

    private function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map($this->canonicalize(...), $value);
        }

        ksort($value);

        foreach ($value as $key => $item) {
            $value[$key] = $this->canonicalize($item);
        }

        return $value;
    }
}
