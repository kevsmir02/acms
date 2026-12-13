<?php

namespace App\Enums;

enum AccountRecoveryRequestReason: string
{
    case EligibleVerifiedBinding = 'eligible_verified_binding';
    case UnknownContact = 'unknown_contact';
    case AccountNotActivated = 'account_not_activated';
    case UnlinkedAccount = 'unlinked_account';
    case ClosedMembership = 'closed_membership';
    case PrivilegedAccountRequiresSeparateAuthority = 'privileged_account_requires_separate_authority';
    case SharedContactChannel = 'shared_contact_channel';
    case UnverifiedOrThirdPartyChannel = 'unverified_or_third_party_channel';
}
