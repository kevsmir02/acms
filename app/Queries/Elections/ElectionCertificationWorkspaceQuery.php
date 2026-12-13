<?php

namespace App\Queries\Elections;

use App\Enums\ElectionCertificationHoldStatus;
use App\Http\Presenters\ElectionCertificationPresenter;
use App\Models\CertifiedElectionResult;
use App\Models\Election;
use App\Models\ElectionCertificationHold;
use App\Models\ElectionPosition;
use App\Models\ElectionVoterRollVersion;
use App\Support\Elections\ElectionCertificationSnapshotBuilder;
use App\Support\Elections\ElectionLiveVotingGuard;
use App\Support\Elections\ElectionReportingMetadataBuilder;
use Carbon\CarbonImmutable;

class ElectionCertificationWorkspaceQuery
{
    public const string EXTERNAL_PUBLICATION_NOTICE = 'Public posting of official election results remains strictly external to ACMS. Export or print the verified official handoff record for authorized COMELEC publication under GATE-01.';

    public const string SEPARATION_NOTICE = 'Official certification captures frozen aggregate totals, authoritative roll version, turnout basis, and external adjudication dispositions only. Zero voter names, member identifiers, ballot receipts, or voter-choice links are queried, stored, or disclosed under ADR 0002.';

    public function __construct(
        private readonly ElectionReportingMetadataBuilder $metadataBuilder,
        private readonly ElectionCertificationSnapshotBuilder $snapshotBuilder,
        private readonly ElectionLiveVotingGuard $liveVotingGuard,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function execute(
        Election $election,
        ?CarbonImmutable $asOfUtc = null,
    ): array {
        $nowUtc = ($asOfUtc ?? CarbonImmutable::now('UTC'))->utc();
        $window = $this->metadataBuilder->window($election, $nowUtc);
        $resolvedDenominator = $this->metadataBuilder->resolveDenominator($election);
        $currentRollVersion = $resolvedDenominator['version'];
        $denominator = $resolvedDenominator['data'];

        $holds = ElectionCertificationHold::query()
            ->where('election_id', $election->id)
            ->with([
                'position:id,title',
                'openedBy:id,email',
                'resolvedBy:id,email',
            ])
            ->orderByDesc('opened_at')
            ->orderByDesc('id')
            ->get();

        $certifiedResults = CertifiedElectionResult::query()
            ->where('election_id', $election->id)
            ->with([
                'authoritativeRollVersion:id,version_number,list_source,authority_reference,frozen_at',
                'supersedesResult:id,version_number',
                'supersededByResult:id,version_number',
                'certifiedBy:id,email',
            ])
            ->orderByDesc('version_number')
            ->get();

        $currentCertifiedResult = $certifiedResults->first(
            static fn (CertifiedElectionResult $item): bool => $item->is_current,
        );

        $positions = ElectionPosition::query()
            ->where('election_id', $election->id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'title', 'seat_count']);

        $openHoldsCount = $holds
            ->filter(static fn (ElectionCertificationHold $hold): bool => $hold->status === ElectionCertificationHoldStatus::Open)
            ->count();

        $preview = null;
        $unresolvedTiesCount = 0;

        if ($window['isClosed'] && $currentRollVersion instanceof ElectionVoterRollVersion) {
            $built = $this->snapshotBuilder->build($election, $currentRollVersion, $holds);
            $unresolvedTiesCount = count(array_filter(
                $built['detected_ties'],
                static fn (array $tie): bool => ! $tie['is_adjudicated'],
            ));

            /** @var list<array<string, mixed>> $rawPositions */
            $rawPositions = $built['frozen_totals_snapshot']['positions'];

            $previewPositions = array_map(static function (array $position): array {
                /** @var list<array<string, mixed>> $rawCandidates */
                $rawCandidates = $position['candidates'];

                return [
                    'positionId' => (string) $position['position_id'],
                    'title' => (string) $position['title'],
                    'seatCount' => (int) $position['seat_count'],
                    'isActive' => (bool) $position['is_active'],
                    'totalSelectionsCount' => (int) $position['total_selections_count'],
                    'ballotsMarkingPositionCount' => (int) $position['ballots_marking_position_count'],
                    'positionAbstentionsCount' => isset($position['position_abstentions_count'])
                        ? (int) $position['position_abstentions_count']
                        : null,
                    'tieDetected' => (bool) $position['tie_detected'],
                    'tiedCutoffVoteCount' => isset($position['tied_cutoff_vote_count'])
                        ? (int) $position['tied_cutoff_vote_count']
                        : null,
                    'candidates' => array_map(static fn (array $candidate): array => [
                        'candidateId' => (string) $candidate['candidate_id'],
                        'displayName' => (string) $candidate['display_name'],
                        'candidateCode' => isset($candidate['candidate_code']) ? (string) $candidate['candidate_code'] : null,
                        'status' => (string) $candidate['status'],
                        'statusLabel' => (string) $candidate['status_label'],
                        'voteCount' => (int) $candidate['vote_count'],
                        'shareOfAcceptedBallotsPercent' => isset($candidate['share_of_accepted_ballots_percent'])
                            ? (float) $candidate['share_of_accepted_ballots_percent']
                            : null,
                        'shareOfAcceptedBallotsDisplay' => (string) $candidate['share_of_accepted_ballots_display'],
                    ], $rawCandidates),
                ];
            }, $rawPositions);

            $turnout = $built['turnout_basis_snapshot'];

            $preview = [
                'turnoutBasis' => [
                    'acceptedBallotsCount' => (int) $turnout['accepted_ballots_count'],
                    'admittedDenominatorCount' => (int) $turnout['admitted_denominator_count'],
                    'heldUnresolvedExcludedCount' => (int) $turnout['held_unresolved_excluded_count'],
                    'removedExcludedCount' => (int) $turnout['removed_excluded_count'],
                    'turnoutPercent' => isset($turnout['turnout_percent']) ? (float) $turnout['turnout_percent'] : null,
                    'turnoutPercentDisplay' => (string) $turnout['turnout_percent_display'],
                    'turnoutFormulaBasis' => (string) $turnout['turnout_formula_basis'],
                    'abstentionAllowed' => (bool) $turnout['abstention_allowed'],
                    'abstentionBallotsCount' => isset($turnout['abstention_ballots_count'])
                        ? (int) $turnout['abstention_ballots_count']
                        : null,
                    'ballotsWithSelectionsCount' => (int) $turnout['ballots_with_selections_count'],
                    'totalSelectionsCastCount' => (int) $turnout['total_selections_cast_count'],
                ],
                'positions' => $previewPositions,
                'detectedTies' => array_map(
                    static fn (array $tie): array => ElectionCertificationPresenter::detectedTie($tie),
                    $built['detected_ties'],
                ),
            ];
        }

        $blockingReasons = [];

        if (! $election->isPrepared()) {
            $blockingReasons[] = 'Election preparation must be marked complete before certification.';
        }

        if (! $window['isClosed']) {
            $blockingReasons[] = 'Voting window has not closed yet. Premature certification is prohibited and live candidate tallies are suppressed.';
        }

        if (! $currentRollVersion instanceof ElectionVoterRollVersion) {
            $blockingReasons[] = 'An authoritative frozen Eligible voter roll version is required.';
        }

        if ($openHoldsCount > 0) {
            $blockingReasons[] = sprintf(
                '%d open certification hold(s) must be resolved with external COMELEC adjudication (GATE-01).',
                $openHoldsCount,
            );
        }

        if ($unresolvedTiesCount > 0) {
            $blockingReasons[] = sprintf(
                '%d unresolved seat-boundary tie(s) detected. Open and resolve a tie hold with external COMELEC adjudication (GATE-01).',
                $unresolvedTiesCount,
            );
        }

        $isClearToCertify = $blockingReasons === [];
        $hasCertifiedResult = $currentCertifiedResult instanceof CertifiedElectionResult;

        $governance = $this->metadataBuilder->governance($nowUtc, self::SEPARATION_NOTICE);
        $governance['certificationStatusLabel'] = $hasCertifiedResult
            ? sprintf(
                'Certified Official Result v%d (%s)',
                $currentCertifiedResult->version_number,
                $currentCertifiedResult->certification_date_local->toDateString(),
            )
            : 'Uncertified — awaiting authorized certification';
        $governance['externalPublicationNotice'] = self::EXTERNAL_PUBLICATION_NOTICE;

        return [
            'election' => $this->metadataBuilder->election($election),
            'window' => $window,
            'denominator' => $denominator,
            'readiness' => [
                'isPrepared' => $election->isPrepared(),
                'isWindowClosed' => $window['isClosed'],
                'hasAuthoritativeRoll' => $currentRollVersion instanceof ElectionVoterRollVersion,
                'openHoldsCount' => $openHoldsCount,
                'unresolvedTiesCount' => $unresolvedTiesCount,
                'canCertifyInitial' => $isClearToCertify && ! $hasCertifiedResult,
                'canSupersedeCurrent' => $isClearToCertify && $hasCertifiedResult,
                'blockingReasons' => $blockingReasons,
            ],
            'preview' => $preview,
            'holds' => $holds
                ->map(static fn (ElectionCertificationHold $hold): array => ElectionCertificationPresenter::hold($hold))
                ->values()
                ->all(),
            'holdTypeOptions' => ElectionCertificationPresenter::holdTypeOptions(),
            'positionOptions' => $positions
                ->map(static fn (ElectionPosition $position): array => [
                    'id' => (string) $position->id,
                    'title' => $position->title,
                    'seatCount' => $position->seat_count,
                ])
                ->values()
                ->all(),
            'currentCertifiedResult' => $currentCertifiedResult instanceof CertifiedElectionResult
                ? ElectionCertificationPresenter::certifiedResult($currentCertifiedResult, $this->snapshotBuilder)
                : null,
            'certifiedResults' => $certifiedResults
                ->map(fn (CertifiedElectionResult $item): array => ElectionCertificationPresenter::certifiedResult($item, $this->snapshotBuilder))
                ->values()
                ->all(),
            'governance' => $governance,
            'liveVotingClearance' => $this->liveVotingGuard->statusSummary(),
        ];
    }
}
