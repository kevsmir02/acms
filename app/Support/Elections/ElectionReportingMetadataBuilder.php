<?php

namespace App\Support\Elections;

use App\Enums\ElectionVoterRollEntryStatus;
use App\Enums\ElectionVoterRollVersionStatus;
use App\Models\Election;
use App\Models\ElectionVoterRollEntry;
use App\Models\ElectionVoterRollVersion;
use App\Support\Finance\ManilaReportMonth;
use Carbon\CarbonImmutable;

class ElectionReportingMetadataBuilder
{
    public const string HOLD_REFERENCE = 'GATE-01';

    public const string ADR_REFERENCE = 'ADR 0002';

    /**
     * @return array{
     *     id: string,
     *     electionCode: string,
     *     title: string,
     *     scopeLabel: string|null,
     *     authoritySource: string,
     *     authorityReference: string,
     *     preparationStatus: string,
     *     preparationStatusLabel: string,
     *     votingStatus: string,
     *     votingStatusLabel: string,
     *     isSyntheticRehearsal: bool,
     *     ballotMinSelections: int,
     *     ballotMaxSelections: int,
     *     abstentionAllowed: bool,
     *     interimCountsAuthorized: bool,
     *     interimCountsAuthorityReference: string|null,
     * }
     */
    public function election(Election $election): array
    {
        return [
            'id' => (string) $election->id,
            'electionCode' => $election->election_code,
            'title' => $election->title,
            'scopeLabel' => $election->scope_label,
            'authoritySource' => $election->authority_source,
            'authorityReference' => $election->authority_reference,
            'preparationStatus' => $election->preparation_status->value,
            'preparationStatusLabel' => $election->preparation_status->label(),
            'votingStatus' => $election->voting_status->value,
            'votingStatusLabel' => $election->voting_status->label(),
            'isSyntheticRehearsal' => $election->is_synthetic_rehearsal,
            'ballotMinSelections' => $election->ballot_min_selections,
            'ballotMaxSelections' => $election->ballot_max_selections,
            'abstentionAllowed' => $election->ballot_min_selections === 0,
            'interimCountsAuthorized' => $election->interim_counts_authorized,
            'interimCountsAuthorityReference' => $election->interim_counts_authority_reference,
        ];
    }

    /**
     * @return array{
     *     state: 'before_open'|'open'|'closed',
     *     stateLabel: string,
     *     opensAt: string,
     *     opensAtManila: string,
     *     closesAt: string,
     *     closesAtManila: string,
     *     isClosed: bool,
     * }
     */
    public function window(Election $election, CarbonImmutable $asOfUtc): array
    {
        $opensAt = $election->voting_opens_at->utc();
        $closesAt = $election->voting_closes_at->utc();

        if ($asOfUtc->lessThan($opensAt)) {
            $state = 'before_open';
            $stateLabel = 'Before voting window';
            $isClosed = false;
        } elseif ($asOfUtc->greaterThan($closesAt)) {
            $state = 'closed';
            $stateLabel = 'Voting window closed';
            $isClosed = true;
        } else {
            $state = 'open';
            $stateLabel = 'Voting window open';
            $isClosed = false;
        }

        return [
            'state' => $state,
            'stateLabel' => $stateLabel,
            'opensAt' => $opensAt->toIso8601String(),
            'opensAtManila' => (string) ManilaReportMonth::formatManilaTimestamp($opensAt),
            'closesAt' => $closesAt->toIso8601String(),
            'closesAtManila' => (string) ManilaReportMonth::formatManilaTimestamp($closesAt),
            'isClosed' => $isClosed,
        ];
    }

    /**
     * @return array{
     *     version: ElectionVoterRollVersion|null,
     *     data: array{
     *         hasAuthoritativeRoll: bool,
     *         rollVersionId: string|null,
     *         versionNumber: int|null,
     *         listSource: string|null,
     *         authorityReference: string|null,
     *         frozenAt: string|null,
     *         frozenAtManila: string|null,
     *         admittedCount: int,
     *         heldUnresolvedCount: int,
     *         removedCount: int,
     *         frozenVersionsCount: int,
     *         isEmpty: bool,
     *     },
     * }
     */
    public function resolveDenominator(Election $election): array
    {
        $frozenVersionsCount = ElectionVoterRollVersion::query()
            ->where('election_id', $election->id)
            ->where('status', ElectionVoterRollVersionStatus::Frozen->value)
            ->count();

        $currentVersion = ElectionVoterRollVersion::query()
            ->where('election_id', $election->id)
            ->where('status', ElectionVoterRollVersionStatus::Frozen->value)
            ->where('is_current', true)
            ->first();

        if (! $currentVersion instanceof ElectionVoterRollVersion) {
            return [
                'version' => null,
                'data' => [
                    'hasAuthoritativeRoll' => false,
                    'rollVersionId' => null,
                    'versionNumber' => null,
                    'listSource' => null,
                    'authorityReference' => null,
                    'frozenAt' => null,
                    'frozenAtManila' => null,
                    'admittedCount' => 0,
                    'heldUnresolvedCount' => 0,
                    'removedCount' => 0,
                    'frozenVersionsCount' => $frozenVersionsCount,
                    'isEmpty' => true,
                ],
            ];
        }

        $admittedCount = ElectionVoterRollEntry::query()
            ->where('election_id', $election->id)
            ->where('election_voter_roll_version_id', $currentVersion->id)
            ->where('entry_status', ElectionVoterRollEntryStatus::Admitted->value)
            ->where('grants_roll_eligibility', true)
            ->count();

        $heldUnresolvedCount = ElectionVoterRollEntry::query()
            ->where('election_id', $election->id)
            ->where('election_voter_roll_version_id', $currentVersion->id)
            ->where('entry_status', ElectionVoterRollEntryStatus::HeldUnresolved->value)
            ->count();

        $removedCount = ElectionVoterRollEntry::query()
            ->where('election_id', $election->id)
            ->where('election_voter_roll_version_id', $currentVersion->id)
            ->where('entry_status', ElectionVoterRollEntryStatus::Removed->value)
            ->count();

        return [
            'version' => $currentVersion,
            'data' => [
                'hasAuthoritativeRoll' => true,
                'rollVersionId' => (string) $currentVersion->id,
                'versionNumber' => $currentVersion->version_number,
                'listSource' => $currentVersion->list_source,
                'authorityReference' => $currentVersion->authority_reference,
                'frozenAt' => $currentVersion->frozen_at?->utc()->toIso8601String(),
                'frozenAtManila' => ManilaReportMonth::formatManilaTimestamp($currentVersion->frozen_at),
                'admittedCount' => $admittedCount,
                'heldUnresolvedCount' => $heldUnresolvedCount,
                'removedCount' => $removedCount,
                'frozenVersionsCount' => $frozenVersionsCount,
                'isEmpty' => $admittedCount === 0,
            ],
        ];
    }

    /**
     * @return array{percent: float|null, display: string}
     */
    public function percentage(int $numerator, int $denominator): array
    {
        if ($denominator <= 0) {
            return [
                'percent' => null,
                'display' => 'N/A',
            ];
        }

        $rounded = round(($numerator / $denominator) * 100, 2);

        return [
            'percent' => $rounded,
            'display' => sprintf('%.2f%%', $rounded),
        ];
    }

    /**
     * @return array{
     *     holdReference: string,
     *     adrReference: string,
     *     certificationStatusLabel: string,
     *     audienceAndFormulaNotice: string,
     *     separationNotice: string,
     *     generatedAtUtc: string,
     *     generatedAtManila: string,
     *     timezone: string,
     * }
     */
    public function governance(CarbonImmutable $generatedAtUtc, string $separationNotice): array
    {
        $utc = $generatedAtUtc->utc();

        return [
            'holdReference' => self::HOLD_REFERENCE,
            'adrReference' => self::ADR_REFERENCE,
            'certificationStatusLabel' => 'Uncertified — certification requires separate E5 authority',
            'audienceAndFormulaNotice' => 'Live audiences, official turnout formula, and result certification remain governed by COMELEC under GATE-01. Synthetic reporting confers no live election authority.',
            'separationNotice' => $separationNotice,
            'generatedAtUtc' => $utc->toIso8601String(),
            'generatedAtManila' => (string) ManilaReportMonth::formatManilaTimestamp($utc),
            'timezone' => ManilaReportMonth::TIMEZONE,
        ];
    }
}
