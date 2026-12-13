<?php

namespace App\Enums;

enum ElectionSetupEventType: string
{
    case ElectionCreated = 'election_created';
    case ElectionUpdated = 'election_updated';
    case PositionAdded = 'position_added';
    case PositionUpdated = 'position_updated';
    case PositionDeactivated = 'position_deactivated';
    case CandidateAdded = 'candidate_added';
    case CandidateReplaced = 'candidate_replaced';
    case CandidateWithdrawn = 'candidate_withdrawn';
    case PreparationCompleted = 'preparation_completed';
    case ReturnedToDraft = 'returned_to_draft';

    public function label(): string
    {
        return match ($this) {
            self::ElectionCreated => 'Election Created',
            self::ElectionUpdated => 'Election Updated',
            self::PositionAdded => 'Position Added',
            self::PositionUpdated => 'Position Updated',
            self::PositionDeactivated => 'Position Deactivated',
            self::CandidateAdded => 'Candidate Added',
            self::CandidateReplaced => 'Candidate Replaced',
            self::CandidateWithdrawn => 'Candidate Withdrawn',
            self::PreparationCompleted => 'Preparation Completed',
            self::ReturnedToDraft => 'Returned to Draft',
        };
    }
}
