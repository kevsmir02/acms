<?php

namespace App\Enums;

enum ReturnedControlBatchRowConflictReason: string
{
    case UnsupportedRowShape = 'unsupported_row_shape';
    case MissingOrInvalidControlNumber = 'missing_or_invalid_control_number';
    case MissingMemberIdentity = 'missing_member_identity';
    case AmbiguousSameNameMember = 'ambiguous_same_name_member';
    case UnmatchedMember = 'unmatched_member';
    case UnconfirmedMemberMatch = 'unconfirmed_member_match';
    case MemberIdentifierMismatch = 'member_identifier_mismatch';
    case MissingFiscalPeriod = 'missing_fiscal_period';
    case MissingReturnDate = 'missing_return_date';
    case InvalidExternalDate = 'invalid_external_date';
    case CompoundControlReference = 'compound_control_reference';
    case RepeatedControlNumberWithinBatch = 'repeated_control_number_within_batch';
    case RepeatedControlNumberAcrossMembers = 'repeated_control_number_across_members';
    case RepeatedControlNumberConflict = 'repeated_control_number_conflict';
    case RepeatedControlNumberIssuedCertificate = 'repeated_control_number_issued_certificate';
    case PendingRemittanceEvidence = 'pending_remittance_evidence';
    case UnresolvedRemittanceReference = 'unresolved_remittance_reference';
    case UnconfirmedMultiReportLinkage = 'unconfirmed_multi_report_linkage';
    case IncompleteNoRemittanceEvidence = 'incomplete_no_remittance_evidence';

    public function label(): string
    {
        return match ($this) {
            self::UnsupportedRowShape => 'Unsupported row shape',
            self::MissingOrInvalidControlNumber => 'Missing or invalid control number',
            self::MissingMemberIdentity => 'Missing member identity',
            self::AmbiguousSameNameMember => 'Same-name Member ambiguity',
            self::UnmatchedMember => 'Unmatched reported Member',
            self::UnconfirmedMemberMatch => 'Unconfirmed Member match',
            self::MemberIdentifierMismatch => 'Member identifier mismatch',
            self::MissingFiscalPeriod => 'Missing fiscal period',
            self::MissingReturnDate => 'Missing external return date',
            self::InvalidExternalDate => 'Invalid external date',
            self::CompoundControlReference => 'Compound control reference',
            self::RepeatedControlNumberWithinBatch => 'Repeated control number within batch',
            self::RepeatedControlNumberAcrossMembers => 'Repeated control number across Members',
            self::RepeatedControlNumberConflict => 'Repeated control number conflict',
            self::RepeatedControlNumberIssuedCertificate => 'Repeated control number on issued COGS certificate',
            self::PendingRemittanceEvidence => 'Pending remittance or exception evidence',
            self::UnresolvedRemittanceReference => 'Unresolved filing or request reference',
            self::UnconfirmedMultiReportLinkage => 'Unconfirmed multi-report linkage',
            self::IncompleteNoRemittanceEvidence => 'Incomplete no-remittance exception evidence',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::UnsupportedRowShape => 'This row uses an unsupported structure, row kind, linkage mode, or metadata shape and cannot enter pre-assignment review.',
            self::MissingOrInvalidControlNumber => 'The control number is missing, blank, a placeholder, unsafe text, or exceeds allowed length.',
            self::MissingMemberIdentity => 'Neither a canonical Member ID, reported member name, nor reported PMA number was supplied on this row.',
            self::AmbiguousSameNameMember => 'Multiple ACMS Members match this reported name or identifier. Disambiguate using a confirmed PMA number under GATE-04 before review.',
            self::UnmatchedMember => 'The reported Member identity does not match any canonical ACMS Member record.',
            self::UnconfirmedMemberMatch => 'Name text alone matched a Member without a confirming PMA number or canonical Member ID; ACMS never auto-assigns from name text alone.',
            self::MemberIdentifierMismatch => 'The reported PMA number or member name conflicts with the matched canonical ACMS Member record.',
            self::MissingFiscalPeriod => 'No canonical ACMS fiscal year was established from this row. ACMS never infers a fiscal period from a worksheet tab name or date.',
            self::MissingReturnDate => 'No external PMA return date was provided on this row. ACMS preserves missing dates as unknown rather than inferring or defaulting them.',
            self::InvalidExternalDate => 'An external return or issuance date value is not a valid calendar date (YYYY-MM-DD) and was preserved only in raw row inspection metadata.',
            self::CompoundControlReference => 'The returned value contains multiple or compound control-number references and was preserved literally pending GATE-04 identifier resolution.',
            self::RepeatedControlNumberWithinBatch => 'This control number (or a component token) appears on multiple rows in this batch. All colliding rows stay held pending GATE-04 resolution.',
            self::RepeatedControlNumberAcrossMembers => 'This control number (or a component token) is already recorded in returned controls for another Member or unmatched record.',
            self::RepeatedControlNumberConflict => 'This control number (or a component token) is already recorded in returned controls. Existing records remain untouched under GATE-04.',
            self::RepeatedControlNumberIssuedCertificate => 'This control number (or a component token) already appears on an issued COGS certificate record.',
            self::PendingRemittanceEvidence => 'No canonical PMA remittance filing, COGS control-number request, or evidenced no-remittance exception was supplied. Neither tab name nor date identifies a request.',
            self::UnresolvedRemittanceReference => 'One or more reported PMA remittance filing or COGS control-number request references did not match an existing canonical ACMS record.',
            self::UnconfirmedMultiReportLinkage => 'Multiple PMA remittance filings were referenced without a shared confirmed canonical COGS control-number request link.',
            self::IncompleteNoRemittanceEvidence => 'The no-remittance exception is missing a valid reason, verifiable evidence source, descriptive evidence basis, or explicit confirmation.',
        };
    }
}
