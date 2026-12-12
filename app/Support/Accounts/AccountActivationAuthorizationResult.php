<?php

namespace App\Support\Accounts;

use App\Models\AccountHandoffToken;
use App\Models\AccountVerificationDecision;

final readonly class AccountActivationAuthorizationResult
{
    public function __construct(
        public AccountVerificationDecision $decision,
        public AccountHandoffToken $handoffToken,
        public string $rawToken,
    ) {}
}
