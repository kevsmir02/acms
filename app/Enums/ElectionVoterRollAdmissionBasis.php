<?php

namespace App\Enums;

enum ElectionVoterRollAdmissionBasis: string
{
    case ApprovedRollList = 'approved_roll_list';
    case NewlyAdmitted = 'newly_admitted';
    case ApprovedExempt = 'approved_exempt';
    case DisputedEligibility = 'disputed_eligibility';
    case DuplicateIdentity = 'duplicate_identity';
    case UnmatchedIdentity = 'unmatched_identity';
    case ContactChannelHold = 'contact_channel_hold';
    case RemovedFromRoll = 'removed_from_roll';

    public function label(): string
    {
        return match ($this) {
            self::ApprovedRollList => 'Approved Roll List',
            self::NewlyAdmitted => 'Newly Admitted',
            self::ApprovedExempt => 'Approved Exempt Voter',
            self::DisputedEligibility => 'Disputed Eligibility',
            self::DuplicateIdentity => 'Duplicate Identity Hold',
            self::UnmatchedIdentity => 'Unmatched Identity',
            self::ContactChannelHold => 'Contact Channel Hold',
            self::RemovedFromRoll => 'Removed from Roll',
        };
    }

    public function entryStatus(): ElectionVoterRollEntryStatus
    {
        return match ($this) {
            self::ApprovedRollList, self::NewlyAdmitted, self::ApprovedExempt => ElectionVoterRollEntryStatus::Admitted,
            self::DisputedEligibility, self::DuplicateIdentity, self::UnmatchedIdentity, self::ContactChannelHold => ElectionVoterRollEntryStatus::HeldUnresolved,
            self::RemovedFromRoll => ElectionVoterRollEntryStatus::Removed,
        };
    }

    /**
     * @return list<self>
     */
    public static function admissionCases(): array
    {
        return [
            self::ApprovedRollList,
            self::NewlyAdmitted,
            self::ApprovedExempt,
        ];
    }

    /**
     * @return list<self>
     */
    public static function holdCases(): array
    {
        return [
            self::DisputedEligibility,
            self::DuplicateIdentity,
            self::UnmatchedIdentity,
            self::ContactChannelHold,
        ];
    }
}
