<?php

namespace App\Enums;

enum MemberIdentityDecisionOutcome: string
{
    case HoldForReview = 'hold_for_review';
    case ConfirmPlaceholder = 'confirm_placeholder';
    case ConfirmDualRole = 'confirm_dual_role';
    case KeepSeparateIdentities = 'keep_separate_identities';
    case AuthorizeNonconflictingMapping = 'authorize_nonconflicting_mapping';
    case HoldExistingAccountMergeGate05 = 'hold_existing_account_merge_gate_05';

    public function label(): string
    {
        return match ($this) {
            self::HoldForReview => 'Hold for further review',
            self::ConfirmPlaceholder => 'Confirm placeholder (no mapping)',
            self::ConfirmDualRole => 'Confirm dual role (single person, no merge)',
            self::KeepSeparateIdentities => 'Keep separate identities',
            self::AuthorizeNonconflictingMapping => 'Authorize nonconflicting mapping',
            self::HoldExistingAccountMergeGate05 => 'Hold existing-account merge (GATE-05)',
        };
    }

    public function resultingResolutionStatus(): MemberIdentityResolutionStatus
    {
        return match ($this) {
            self::HoldForReview => MemberIdentityResolutionStatus::HeldForReview,
            self::ConfirmPlaceholder => MemberIdentityResolutionStatus::ConfirmedPlaceholder,
            self::ConfirmDualRole => MemberIdentityResolutionStatus::ConfirmedDualRole,
            self::KeepSeparateIdentities => MemberIdentityResolutionStatus::KeptSeparate,
            self::AuthorizeNonconflictingMapping => MemberIdentityResolutionStatus::MappingAuthorized,
            self::HoldExistingAccountMergeGate05 => MemberIdentityResolutionStatus::MergeHeldGate05,
        };
    }

    public function requiresTargetMember(): bool
    {
        return in_array($this, [
            self::ConfirmDualRole,
            self::AuthorizeNonconflictingMapping,
        ], true);
    }

    public function requiresEvidenceReference(): bool
    {
        return in_array($this, [
            self::ConfirmDualRole,
            self::KeepSeparateIdentities,
            self::AuthorizeNonconflictingMapping,
            self::HoldExistingAccountMergeGate05,
        ], true);
    }

    public function isCompatibleWith(MemberIdentityClassification $classification): bool
    {
        return match ($this) {
            self::HoldForReview => $classification !== MemberIdentityClassification::Unclassified,
            self::ConfirmPlaceholder => $classification === MemberIdentityClassification::Placeholder,
            self::ConfirmDualRole => $classification === MemberIdentityClassification::DualRole,
            self::KeepSeparateIdentities,
            self::AuthorizeNonconflictingMapping,
            self::HoldExistingAccountMergeGate05 => $classification === MemberIdentityClassification::CompetingIdentifier,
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
