<?php

namespace App\Support\Elections;

use App\Enums\ElectionVoterRollEntryStatus;
use App\Enums\ElectionVoterRollVersionStatus;
use App\Models\Election;
use App\Models\ElectionVoterRollEntry;
use App\Models\ElectionVoterRollVersion;
use App\Models\Member;

class ElectionVoterRollEligibilityLookup
{
    public function __construct(
        private readonly ElectionLiveVotingGuard $liveVotingGuard,
    ) {}

    public function isMemberEligibleOnCurrentRoll(Election $election, Member $member): bool
    {
        return $this->evaluateMember($election, $member)['eligible'];
    }

    /**
     * @return array{
     *     version: ElectionVoterRollVersion|null,
     *     entry: ElectionVoterRollEntry|null
     * }
     */
    public function findLockedCurrentAdmittedEntry(Election $election, Member $member): array
    {
        $currentVersion = ElectionVoterRollVersion::query()
            ->where('election_id', $election->id)
            ->where('status', ElectionVoterRollVersionStatus::Frozen->value)
            ->where('is_current', true)
            ->sharedLock()
            ->first();

        if (! $currentVersion instanceof ElectionVoterRollVersion) {
            return [
                'version' => null,
                'entry' => null,
            ];
        }

        $admittedEntry = ElectionVoterRollEntry::query()
            ->where('election_id', $election->id)
            ->where('election_voter_roll_version_id', $currentVersion->id)
            ->where('member_id', $member->id)
            ->where('entry_status', ElectionVoterRollEntryStatus::Admitted->value)
            ->where('grants_roll_eligibility', true)
            ->sharedLock()
            ->first();

        return [
            'version' => $currentVersion,
            'entry' => $admittedEntry instanceof ElectionVoterRollEntry ? $admittedEntry : null,
        ];
    }

    /**
     * @return array{
     *     eligible: bool,
     *     liveVotingEnabled: bool,
     *     holdReference: string,
     *     currentVersionNumber: int|null,
     *     entryStatus: string|null,
     *     admissionBasis: string|null,
     *     reason: string
     * }
     */
    public function evaluateMember(Election $election, Member $member): array
    {
        $currentVersion = ElectionVoterRollVersion::query()
            ->where('election_id', $election->id)
            ->where('status', ElectionVoterRollVersionStatus::Frozen->value)
            ->where('is_current', true)
            ->first();

        if ($currentVersion === null) {
            return [
                'eligible' => false,
                'liveVotingEnabled' => $this->liveVotingGuard->isLiveVotingEnabled(),
                'holdReference' => ElectionLiveVotingGuard::HOLD_REFERENCE,
                'currentVersionNumber' => null,
                'entryStatus' => null,
                'admissionBasis' => null,
                'reason' => 'No frozen current Eligible voter roll exists for this Election.',
            ];
        }

        $admittedEntry = ElectionVoterRollEntry::query()
            ->where('election_id', $election->id)
            ->where('election_voter_roll_version_id', $currentVersion->id)
            ->where('member_id', $member->id)
            ->where('entry_status', ElectionVoterRollEntryStatus::Admitted->value)
            ->where('grants_roll_eligibility', true)
            ->first();

        if ($admittedEntry !== null) {
            return [
                'eligible' => true,
                'liveVotingEnabled' => $this->liveVotingGuard->isLiveVotingEnabled(),
                'holdReference' => ElectionLiveVotingGuard::HOLD_REFERENCE,
                'currentVersionNumber' => $currentVersion->version_number,
                'entryStatus' => $admittedEntry->entry_status->value,
                'admissionBasis' => $admittedEntry->admission_basis->value,
                'reason' => sprintf(
                    'Admitted on frozen Eligible voter roll version %d (%s). Live voting remains disabled under %s.',
                    $currentVersion->version_number,
                    $admittedEntry->admission_basis->label(),
                    ElectionLiveVotingGuard::HOLD_REFERENCE,
                ),
            ];
        }

        $nonAdmittedEntry = ElectionVoterRollEntry::query()
            ->where('election_id', $election->id)
            ->where('election_voter_roll_version_id', $currentVersion->id)
            ->where('member_id', $member->id)
            ->orderByDesc('id')
            ->first();

        if ($nonAdmittedEntry !== null) {
            return [
                'eligible' => false,
                'liveVotingEnabled' => $this->liveVotingGuard->isLiveVotingEnabled(),
                'holdReference' => ElectionLiveVotingGuard::HOLD_REFERENCE,
                'currentVersionNumber' => $currentVersion->version_number,
                'entryStatus' => $nonAdmittedEntry->entry_status->value,
                'admissionBasis' => $nonAdmittedEntry->admission_basis->value,
                'reason' => sprintf(
                    'Excluded on frozen Eligible voter roll version %d (%s). Unresolved, held, and removed entries grant no voting access.',
                    $currentVersion->version_number,
                    $nonAdmittedEntry->admission_basis->label(),
                ),
            ];
        }

        return [
            'eligible' => false,
            'liveVotingEnabled' => $this->liveVotingGuard->isLiveVotingEnabled(),
            'holdReference' => ElectionLiveVotingGuard::HOLD_REFERENCE,
            'currentVersionNumber' => $currentVersion->version_number,
            'entryStatus' => null,
            'admissionBasis' => null,
            'reason' => sprintf(
                'Not listed as an admitted voter on frozen Eligible voter roll version %d. Membership, confirmed payments, COGS issuance, and contact emails do not automatically grant voting eligibility.',
                $currentVersion->version_number,
            ),
        ];
    }
}
