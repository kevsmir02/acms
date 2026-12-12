<?php

namespace App\Enums;

enum MemberAdminEventType: string
{
    case Created = 'created';
    case Updated = 'updated';
    case SignInAccountLinked = 'sign_in_account_linked';
    case AccountActivationAuthorized = 'account_activation_authorized';
    case AccountActivationRevoked = 'account_activation_revoked';
    case AccountRecoveryAuthorized = 'account_recovery_authorized';
    case AccountRecoveryRevoked = 'account_recovery_revoked';
    case AssistedAccountActivationAuthorized = 'assisted_account_activation_authorized';
    case AssistedAccountActivationRevoked = 'assisted_account_activation_revoked';
    case AssistedAccountRecoveryAuthorized = 'assisted_account_recovery_authorized';
    case AssistedAccountRecoveryRevoked = 'assisted_account_recovery_revoked';
    case MembershipClosed = 'membership_closed';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Member enrolled',
            self::Updated => 'Record updated',
            self::SignInAccountLinked => 'Sign-in account linked',
            self::AccountActivationAuthorized => 'Activation authorized',
            self::AccountActivationRevoked => 'Activation revoked',
            self::AccountRecoveryAuthorized => 'Recovery authorized',
            self::AccountRecoveryRevoked => 'Recovery revoked',
            self::AssistedAccountActivationAuthorized => 'Assisted activation authorized',
            self::AssistedAccountActivationRevoked => 'Assisted activation revoked',
            self::AssistedAccountRecoveryAuthorized => 'Assisted recovery authorized',
            self::AssistedAccountRecoveryRevoked => 'Assisted recovery revoked',
            self::MembershipClosed => 'Membership closed (deceased)',
        };
    }
}
