<?php

namespace App\Enums;

enum ReturnedControlHoldReason: string
{
    case AmbiguousSameNameMember = 'ambiguous_same_name_member';
    case UnmatchedMember = 'unmatched_member';
    case UnconfirmedMemberMatch = 'unconfirmed_member_match';
    case MemberIdentifierMismatch = 'member_identifier_mismatch';
    case MissingFiscalPeriod = 'missing_fiscal_period';
    case CompoundControlReference = 'compound_control_reference';
    case RepeatedControlNumberAcrossMembers = 'repeated_control_number_across_members';
    case RepeatedControlNumberConflict = 'repeated_control_number_conflict';
    case PendingRemittanceEvidence = 'pending_remittance_evidence';

    public function label(): string
    {
        return match ($this) {
            self::AmbiguousSameNameMember => 'Same-name Member ambiguity',
            self::UnmatchedMember => 'Unmatched reported Member',
            self::UnconfirmedMemberMatch => 'Unconfirmed Member match',
            self::MemberIdentifierMismatch => 'Member identifier mismatch',
            self::MissingFiscalPeriod => 'Missing fiscal period',
            self::CompoundControlReference => 'Compound control reference',
            self::RepeatedControlNumberAcrossMembers => 'Repeated control number across Members',
            self::RepeatedControlNumberConflict => 'Repeated control number conflict',
            self::PendingRemittanceEvidence => 'Pending remittance or exception evidence',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::AmbiguousSameNameMember => 'Multiple ACMS Members share this name. Disambiguate using a confirmed PMA number or authorized review under GATE-04 before assignment.',
            self::UnmatchedMember => 'The reported Member identity does not match any canonical ACMS Member record.',
            self::UnconfirmedMemberMatch => 'A reported Member name was recorded without an explicit canonical Member selection; ACMS does not auto-assign from name text alone.',
            self::MemberIdentifierMismatch => 'The reported PMA number conflicts with the selected canonical Member record.',
            self::MissingFiscalPeriod => 'No canonical ACMS fiscal year was established for this return. ACMS does not infer or default a missing fiscal period.',
            self::CompoundControlReference => 'The returned value contains multiple or compound control-number references and was preserved literally pending GATE-04 identifier resolution.',
            self::RepeatedControlNumberAcrossMembers => 'This control number (or a component token) is already recorded for another Member. Existing records were not overwritten; GATE-04 governs uniqueness scope.',
            self::RepeatedControlNumberConflict => 'This control number (or a component token) is already recorded with different period or return details. Existing records were not overwritten; GATE-04 governs uniqueness scope.',
            self::PendingRemittanceEvidence => 'Neither an evidenced PMA filing/request link nor an evidenced no-remittance exception has been attached yet.',
        };
    }
}
