<?php

namespace App\Queries\Elections;

use App\Enums\ElectionCandidateStatus;
use App\Models\Election;
use App\Models\ElectionBallot;
use App\Models\ElectionBallotSelection;
use App\Models\ElectionPosition;
use App\Support\Elections\ElectionLiveVotingGuard;
use App\Support\Elections\ElectionReportingMetadataBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ElectionAggregateCountQuery
{
    public function __construct(
        private readonly ElectionReportingMetadataBuilder $metadataBuilder,
        private readonly ElectionLiveVotingGuard $liveVotingGuard,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function execute(
        Election $election,
        bool $canViewInterimCounts,
        bool $isFilingView = false,
        ?CarbonImmutable $asOfUtc = null,
    ): array {
        $nowUtc = ($asOfUtc ?? CarbonImmutable::now('UTC'))->utc();
        $window = $this->metadataBuilder->window($election, $nowUtc);
        $resolvedDenominator = $this->metadataBuilder->resolveDenominator($election);
        $denominator = $resolvedDenominator['data'];

        $isClosed = $window['isClosed'];
        $isInterim = ! $isClosed;
        $countsSuppressed = $isInterim && ! $canViewInterimCounts;

        if ($isClosed) {
            $disclosureStatus = 'post_close_authorized';
            $disclosureStatusLabel = 'Post-close aggregate counts (uncertified)';
            $suppressionReason = null;
            $interimAuthorityReference = null;
        } elseif ($canViewInterimCounts) {
            $disclosureStatus = 'interim_authorized';
            $disclosureStatusLabel = 'Authorized interim aggregate counts (voting window not closed · uncertified)';
            $suppressionReason = null;
            $interimAuthorityReference = $election->interim_counts_authority_reference;
        } else {
            $disclosureStatus = 'interim_suppressed';
            $disclosureStatusLabel = 'Interim aggregate counts suppressed until voting closes';
            $interimAuthorityReference = null;
            $suppressionReason = $election->interim_counts_authorized
                ? 'Voting window has not closed. Your account lacks interim count authorization (elections.counts.view_interim) required to view interim counts before close.'
                : 'Voting window has not closed and interim count disclosure is disabled for this election by default under GATE-01 and ADR 0002.';
        }

        $reportCode = $isFilingView ? 'EL-CNT-FILE' : 'EL-CNT';
        $reportTitle = $isFilingView
            ? 'Authorized Aggregate Counts Filing'
            : 'Authorized Aggregate Counts Report';

        $separationNotice = 'Aggregate counts are strictly separated from voter identities, participation logs, and ballot receipts under ADR 0002. No named voter-choice links are queried, transmitted, or printable.';

        if ($countsSuppressed) {
            return [
                'reportCode' => $reportCode,
                'reportTitle' => $reportTitle,
                'election' => $this->metadataBuilder->election($election),
                'window' => $window,
                'denominator' => $denominator,
                'disclosure' => [
                    'countsSuppressed' => true,
                    'isInterim' => true,
                    'status' => $disclosureStatus,
                    'statusLabel' => $disclosureStatusLabel,
                    'suppressionReason' => $suppressionReason,
                    'interimAuthorityReference' => null,
                    'canOpenFilingView' => false,
                ],
                'tally' => null,
                'positions' => [],
                'governance' => $this->metadataBuilder->governance($nowUtc, $separationNotice),
                'liveVotingClearance' => $this->liveVotingGuard->statusSummary(),
            ];
        }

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

        $positionTallies = [];

        foreach ($positions as $position) {
            $stats = $positionStats[(int) $position->id] ?? [
                'total_selections' => 0,
                'ballots_marking' => 0,
            ];

            if (! $position->is_active && $stats['total_selections'] === 0) {
                continue;
            }

            $candidateTallies = [];

            foreach ($position->candidates as $candidate) {
                $voteCount = $candidateVoteCounts[(int) $candidate->id] ?? 0;

                if ($candidate->status !== ElectionCandidateStatus::Active && $voteCount === 0) {
                    continue;
                }

                $share = $this->metadataBuilder->percentage($voteCount, $acceptedBallotsCount);

                $candidateTallies[] = [
                    'candidateId' => (string) $candidate->id,
                    'displayName' => $candidate->display_name,
                    'candidateCode' => $candidate->candidate_code,
                    'status' => $candidate->status->value,
                    'statusLabel' => $candidate->status->label(),
                    'voteCount' => $voteCount,
                    'shareOfAcceptedBallotsPercent' => $share['percent'],
                    'shareOfAcceptedBallotsDisplay' => $share['display'],
                ];
            }

            $positionTallies[] = [
                'positionId' => (string) $position->id,
                'title' => $position->title,
                'seatCount' => $position->seat_count,
                'isActive' => $position->is_active,
                'totalSelectionsCount' => $stats['total_selections'],
                'ballotsMarkingPositionCount' => $stats['ballots_marking'],
                'positionAbstentionsCount' => $abstentionAllowed
                    ? max(0, $acceptedBallotsCount - $stats['ballots_marking'])
                    : null,
                'candidates' => $candidateTallies,
            ];
        }

        $admittedDenominatorCount = $denominator['admittedCount'];
        $turnout = $this->metadataBuilder->percentage($acceptedBallotsCount, $admittedDenominatorCount);

        return [
            'reportCode' => $reportCode,
            'reportTitle' => $reportTitle,
            'election' => $this->metadataBuilder->election($election),
            'window' => $window,
            'denominator' => $denominator,
            'disclosure' => [
                'countsSuppressed' => false,
                'isInterim' => $isInterim,
                'status' => $disclosureStatus,
                'statusLabel' => $disclosureStatusLabel,
                'suppressionReason' => null,
                'interimAuthorityReference' => $interimAuthorityReference,
                'canOpenFilingView' => true,
            ],
            'tally' => [
                'acceptedBallotsCount' => $acceptedBallotsCount,
                'admittedDenominatorCount' => $admittedDenominatorCount,
                'turnoutPercent' => $turnout['percent'],
                'turnoutPercentDisplay' => $turnout['display'],
                'turnoutFormulaBasis' => 'Accepted ballots divided by admitted voters on the current frozen Eligible voter roll (provisional synthetic ratio; official formula governed by GATE-01).',
                'abstentionAllowed' => $abstentionAllowed,
                'abstentionBallotsCount' => $abstentionBallotsCount,
                'ballotsWithSelectionsCount' => $ballotsWithSelectionsCount,
                'totalSelectionsCastCount' => $totalSelectionsCastCount,
            ],
            'positions' => $positionTallies,
            'governance' => $this->metadataBuilder->governance($nowUtc, $separationNotice),
            'liveVotingClearance' => $this->liveVotingGuard->statusSummary(),
        ];
    }
}
