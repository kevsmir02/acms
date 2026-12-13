<?php

namespace App\Queries\Elections;

use App\Enums\ElectionVoterRollEntryStatus;
use App\Models\Election;
use App\Models\ElectionVoterParticipation;
use App\Models\ElectionVoterRollEntry;
use App\Models\ElectionVoterRollVersion;
use App\Support\Elections\ElectionLiveVotingGuard;
use App\Support\Elections\ElectionReportingMetadataBuilder;
use App\Support\Finance\ManilaReportMonth;
use Carbon\CarbonImmutable;

class ElectionParticipationReportQuery
{
    public function __construct(
        private readonly ElectionReportingMetadataBuilder $metadataBuilder,
        private readonly ElectionLiveVotingGuard $liveVotingGuard,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function execute(Election $election, ?CarbonImmutable $asOfUtc = null): array
    {
        $nowUtc = ($asOfUtc ?? CarbonImmutable::now('UTC'))->utc();
        $resolvedDenominator = $this->metadataBuilder->resolveDenominator($election);
        $currentVersion = $resolvedDenominator['version'];
        $denominator = $resolvedDenominator['data'];

        /** @var array<int, bool> $currentAdmittedMemberLookup */
        $currentAdmittedMemberLookup = [];

        if ($currentVersion instanceof ElectionVoterRollVersion) {
            $memberIds = ElectionVoterRollEntry::query()
                ->where('election_id', $election->id)
                ->where('election_voter_roll_version_id', $currentVersion->id)
                ->where('entry_status', ElectionVoterRollEntryStatus::Admitted->value)
                ->where('grants_roll_eligibility', true)
                ->whereNotNull('member_id')
                ->pluck('member_id')
                ->all();

            foreach ($memberIds as $memberId) {
                $currentAdmittedMemberLookup[(int) $memberId] = true;
            }
        }

        $participations = ElectionVoterParticipation::query()
            ->where('election_id', $election->id)
            ->with([
                'member' => static function ($query): void {
                    $query->with('classification:id,name')->select([
                        'id',
                        'first_name',
                        'middle_name',
                        'last_name',
                        'pma_number',
                        'prc_number',
                        'membership_classification_id',
                        'membership_classification',
                    ]);
                },
                'voterRollVersion:id,version_number,list_source',
            ])
            ->orderBy('confirmed_at')
            ->orderBy('id')
            ->get();

        $onCurrentRollCount = 0;
        $priorRollOnlyCount = 0;
        $participantRows = [];

        foreach ($participations as $participation) {
            $isAdmittedOnCurrentRoll = isset($currentAdmittedMemberLookup[(int) $participation->member_id]);

            if ($isAdmittedOnCurrentRoll) {
                $onCurrentRollCount++;
            } else {
                $priorRollOnlyCount++;
            }

            if ($currentVersion === null) {
                $currentRollStatusLabel = 'No current frozen roll';
            } elseif ($isAdmittedOnCurrentRoll) {
                $currentRollStatusLabel = sprintf('Admitted on current v%d', $currentVersion->version_number);
            } else {
                $currentRollStatusLabel = 'Recorded on prior roll only';
            }

            $member = $participation->member;
            $confirmedAtUtc = $participation->confirmed_at->utc();

            $participantRows[] = [
                'participationId' => (string) $participation->id,
                'memberId' => (string) $participation->member_id,
                'memberFullName' => $member !== null ? $member->fullName() : 'Unknown member',
                'pmaNumber' => $member?->pma_number,
                'prcNumber' => $member?->prc_number,
                'membershipClassification' => $member !== null
                    ? ($member->classification->name ?? $member->membership_classification)
                    : 'Unknown classification',
                'confirmedAt' => $confirmedAtUtc->toIso8601String(),
                'confirmedAtManila' => (string) ManilaReportMonth::formatManilaTimestamp($confirmedAtUtc),
                'recordedRollVersionNumber' => $participation->voterRollVersion?->version_number,
                'recordedRollListSource' => $participation->voterRollVersion?->list_source,
                'isAdmittedOnCurrentRoll' => $isAdmittedOnCurrentRoll,
                'currentRollStatusLabel' => $currentRollStatusLabel,
            ];
        }

        $confirmedParticipationsCount = count($participantRows);
        $admittedDenominatorCount = $denominator['admittedCount'];
        $turnout = $this->metadataBuilder->percentage($confirmedParticipationsCount, $admittedDenominatorCount);

        return [
            'reportCode' => 'EL-PART',
            'reportTitle' => 'Authorized Voter Participation Report',
            'election' => $this->metadataBuilder->election($election),
            'window' => $this->metadataBuilder->window($election, $nowUtc),
            'denominator' => $denominator,
            'summary' => [
                'confirmedParticipationsCount' => $confirmedParticipationsCount,
                'participationsOnCurrentRollCount' => $onCurrentRollCount,
                'participationsPriorRollOnlyCount' => $priorRollOnlyCount,
                'admittedDenominatorCount' => $admittedDenominatorCount,
                'turnoutPercent' => $turnout['percent'],
                'turnoutPercentDisplay' => $turnout['display'],
                'turnoutFormulaBasis' => 'Confirmed participations divided by admitted voters on the current frozen Eligible voter roll (provisional synthetic ratio; official formula governed by GATE-01).',
            ],
            'participants' => $participantRows,
            'governance' => $this->metadataBuilder->governance(
                $nowUtc,
                'Participation reporting is strictly separated from ballot contents and aggregate candidate tallies under ADR 0002. No ballot identifiers, receipts, or candidate selections are queried or displayed.',
            ),
            'liveVotingClearance' => $this->liveVotingGuard->statusSummary(),
        ];
    }
}
