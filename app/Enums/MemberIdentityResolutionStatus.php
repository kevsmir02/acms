<?php

namespace App\Enums;

enum MemberIdentityResolutionStatus: string
{
    case HeldForReview = 'held_for_review';
    case ConfirmedPlaceholder = 'confirmed_placeholder';
    case ConfirmedDualRole = 'confirmed_dual_role';
    case KeptSeparate = 'kept_separate';
    case MappingAuthorized = 'mapping_authorized';
    case MappingApplied = 'mapping_applied';
    case MergeHeldGate05 = 'merge_held_gate_05';
    case PendingDecisionReview = 'pending_decision_review';

    public function label(): string
    {
        return match ($this) {
            self::HeldForReview => 'Held for review',
            self::ConfirmedPlaceholder => 'Confirmed placeholder',
            self::ConfirmedDualRole => 'Confirmed dual role',
            self::KeptSeparate => 'Kept separate',
            self::MappingAuthorized => 'Mapping authorized (pending apply)',
            self::MappingApplied => 'Mapping applied',
            self::MergeHeldGate05 => 'Merge held (GATE-05)',
            self::PendingDecisionReview => 'Changed decision pending review',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(
            static fn (self $case): string => $case->value,
            self::cases(),
        );
    }
}
