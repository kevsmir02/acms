<?php

namespace App\Http\Presenters;

use App\Enums\ElectionCertificationHoldType;
use App\Models\CertifiedElectionResult;
use App\Models\ElectionCertificationHold;
use App\Support\Elections\ElectionCertificationSnapshotBuilder;
use App\Support\Finance\ManilaReportMonth;

class ElectionCertificationPresenter
{
    /**
     * @return list<array{value: string, label: string}>
     */
    public static function holdTypeOptions(): array
    {
        return array_map(
            static fn (ElectionCertificationHoldType $type): array => [
                'value' => $type->value,
                'label' => $type->label(),
            ],
            ElectionCertificationHoldType::cases(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function hold(ElectionCertificationHold $hold): array
    {
        return [
            'id' => (string) $hold->id,
            'holdType' => $hold->hold_type->value,
            'holdTypeLabel' => $hold->hold_type->label(),
            'status' => $hold->status->value,
            'statusLabel' => $hold->status->label(),
            'positionId' => $hold->election_position_id !== null ? (string) $hold->election_position_id : null,
            'positionTitle' => $hold->position?->title,
            'title' => $hold->title,
            'summary' => $hold->summary,
            'authorityReference' => $hold->authority_reference,
            'openedAt' => $hold->opened_at->utc()->toIso8601String(),
            'openedAtManila' => (string) ManilaReportMonth::formatManilaTimestamp($hold->opened_at),
            'openedByEmail' => $hold->openedBy?->email,
            'resolvedAt' => $hold->resolved_at?->utc()->toIso8601String(),
            'resolvedAtManila' => ManilaReportMonth::formatManilaTimestamp($hold->resolved_at),
            'resolvedByEmail' => $hold->resolvedBy?->email,
            'adjudicationAuthorityReference' => $hold->adjudication_authority_reference,
            'adjudicationDisposition' => $hold->adjudication_disposition,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function certifiedResult(
        CertifiedElectionResult $result,
        ElectionCertificationSnapshotBuilder $snapshotBuilder,
    ): array {
        $turnout = $result->turnout_basis_snapshot;
        $totals = $result->frozen_totals_snapshot;
        $adjudication = $result->adjudication_snapshot;

        /** @var list<array<string, mixed>> $rawPositions */
        $rawPositions = is_array($totals['positions'] ?? null) ? $totals['positions'] : [];

        $positions = array_map(static function (array $position): array {
            /** @var list<array<string, mixed>> $rawCandidates */
            $rawCandidates = is_array($position['candidates'] ?? null) ? $position['candidates'] : [];

            return [
                'positionId' => (string) ($position['position_id'] ?? ''),
                'title' => (string) ($position['title'] ?? ''),
                'seatCount' => (int) ($position['seat_count'] ?? 0),
                'isActive' => (bool) ($position['is_active'] ?? true),
                'totalSelectionsCount' => (int) ($position['total_selections_count'] ?? 0),
                'ballotsMarkingPositionCount' => (int) ($position['ballots_marking_position_count'] ?? 0),
                'positionAbstentionsCount' => isset($position['position_abstentions_count'])
                    ? (int) $position['position_abstentions_count']
                    : null,
                'tieDetected' => (bool) ($position['tie_detected'] ?? false),
                'tiedCutoffVoteCount' => isset($position['tied_cutoff_vote_count'])
                    ? (int) $position['tied_cutoff_vote_count']
                    : null,
                'candidates' => array_map(static fn (array $candidate): array => [
                    'candidateId' => (string) ($candidate['candidate_id'] ?? ''),
                    'displayName' => (string) ($candidate['display_name'] ?? ''),
                    'candidateCode' => isset($candidate['candidate_code']) ? (string) $candidate['candidate_code'] : null,
                    'status' => (string) ($candidate['status'] ?? 'active'),
                    'statusLabel' => (string) ($candidate['status_label'] ?? 'Active'),
                    'voteCount' => (int) ($candidate['vote_count'] ?? 0),
                    'shareOfAcceptedBallotsPercent' => isset($candidate['share_of_accepted_ballots_percent'])
                        ? (float) $candidate['share_of_accepted_ballots_percent']
                        : null,
                    'shareOfAcceptedBallotsDisplay' => (string) ($candidate['share_of_accepted_ballots_display'] ?? 'N/A'),
                ], $rawCandidates),
            ];
        }, $rawPositions);

        /** @var list<array<string, mixed>> $rawResolvedHolds */
        $rawResolvedHolds = is_array($adjudication['resolved_holds'] ?? null)
            ? $adjudication['resolved_holds']
            : [];

        $resolvedHolds = array_map(static fn (array $hold): array => [
            'holdId' => (string) ($hold['hold_id'] ?? ''),
            'holdType' => (string) ($hold['hold_type'] ?? ''),
            'holdTypeLabel' => (string) ($hold['hold_type_label'] ?? ''),
            'positionId' => isset($hold['position_id']) ? (string) $hold['position_id'] : null,
            'title' => (string) ($hold['title'] ?? ''),
            'authorityReference' => (string) ($hold['authority_reference'] ?? ''),
            'adjudicationAuthorityReference' => (string) ($hold['adjudication_authority_reference'] ?? ''),
            'adjudicationDisposition' => (string) ($hold['adjudication_disposition'] ?? ''),
            'resolvedAt' => isset($hold['resolved_at']) ? (string) $hold['resolved_at'] : null,
        ], $rawResolvedHolds);

        return [
            'id' => (string) $result->id,
            'versionNumber' => $result->version_number,
            'isCurrent' => $result->is_current,
            'supersedesResultId' => $result->supersedes_result_id !== null ? (string) $result->supersedes_result_id : null,
            'supersedesVersionNumber' => $result->supersedesResult?->version_number,
            'supersededByResultId' => $result->superseded_by_result_id !== null ? (string) $result->superseded_by_result_id : null,
            'supersededByVersionNumber' => $result->supersededByResult?->version_number,
            'supersededAt' => $result->superseded_at?->utc()->toIso8601String(),
            'supersededAtManila' => ManilaReportMonth::formatManilaTimestamp($result->superseded_at),
            'authoritativeRollVersionId' => (string) $result->authoritative_roll_version_id,
            'authoritativeRollVersionNumber' => (int) ($turnout['authoritative_roll_version_number'] ?? $result->authoritativeRollVersion->version_number ?? 0),
            'authoritativeRollListSource' => (string) ($turnout['authoritative_roll_list_source'] ?? $result->authoritativeRollVersion->list_source ?? ''),
            'authoritativeRollAuthorityReference' => (string) ($turnout['authoritative_roll_authority_reference'] ?? $result->authoritativeRollVersion->authority_reference ?? ''),
            'authoritativeRollFrozenAt' => isset($turnout['authoritative_roll_frozen_at']) ? (string) $turnout['authoritative_roll_frozen_at'] : null,
            'authorityReference' => $result->authority_reference,
            'certificationNotes' => $result->certification_notes,
            'supersessionAuthorityReference' => $result->supersession_authority_reference,
            'supersessionReason' => $result->supersession_reason,
            'certifiedByEmail' => $result->certifiedBy?->email,
            'certifiedAt' => $result->certified_at->utc()->toIso8601String(),
            'certifiedAtManila' => (string) ManilaReportMonth::formatManilaTimestamp($result->certified_at),
            'certificationDateLocal' => $result->certification_date_local->toDateString(),
            'snapshotSha256' => $result->snapshot_sha256,
            'integrityVerified' => $snapshotBuilder->verifyIntegrity($result),
            'turnoutBasis' => [
                'acceptedBallotsCount' => (int) ($turnout['accepted_ballots_count'] ?? 0),
                'admittedDenominatorCount' => (int) ($turnout['admitted_denominator_count'] ?? 0),
                'heldUnresolvedExcludedCount' => (int) ($turnout['held_unresolved_excluded_count'] ?? 0),
                'removedExcludedCount' => (int) ($turnout['removed_excluded_count'] ?? 0),
                'turnoutPercent' => isset($turnout['turnout_percent']) ? (float) $turnout['turnout_percent'] : null,
                'turnoutPercentDisplay' => (string) ($turnout['turnout_percent_display'] ?? 'N/A'),
                'turnoutFormulaBasis' => (string) ($turnout['turnout_formula_basis'] ?? ''),
                'abstentionAllowed' => (bool) ($turnout['abstention_allowed'] ?? false),
                'abstentionBallotsCount' => isset($turnout['abstention_ballots_count'])
                    ? (int) $turnout['abstention_ballots_count']
                    : null,
                'ballotsWithSelectionsCount' => (int) ($turnout['ballots_with_selections_count'] ?? 0),
                'totalSelectionsCastCount' => (int) ($turnout['total_selections_cast_count'] ?? 0),
            ],
            'positions' => $positions,
            'adjudication' => [
                'externalAdjudicationApplied' => (bool) ($adjudication['external_adjudication_applied'] ?? false),
                'resolvedHolds' => $resolvedHolds,
            ],
        ];
    }

    /**
     * @param  array{
     *     position_id: int,
     *     position_title: string,
     *     seat_count: int,
     *     tied_cutoff_vote_count: int,
     *     tied_candidate_ids: list<int>,
     *     tied_candidate_names: list<string>,
     *     is_adjudicated: bool,
     * }  $tie
     * @return array<string, mixed>
     */
    public static function detectedTie(array $tie): array
    {
        return [
            'positionId' => (string) $tie['position_id'],
            'positionTitle' => $tie['position_title'],
            'seatCount' => $tie['seat_count'],
            'tiedCutoffVoteCount' => $tie['tied_cutoff_vote_count'],
            'tiedCandidateIds' => array_map(static fn (int $id): string => (string) $id, $tie['tied_candidate_ids']),
            'tiedCandidateNames' => $tie['tied_candidate_names'],
            'isAdjudicated' => $tie['is_adjudicated'],
        ];
    }
}
