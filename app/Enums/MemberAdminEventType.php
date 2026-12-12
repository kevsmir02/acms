<?php

namespace App\Enums;

enum MemberAdminEventType: string
{
    case Created = 'created';
    case Updated = 'updated';
    case SignInAccountLinked = 'sign_in_account_linked';
    case AccountActivationAuthorized = 'account_activation_authorized';
    case AccountActivationRevoked = 'account_activation_revoked';
}
