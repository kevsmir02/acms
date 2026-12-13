<?php

namespace App\Support\Accounts;

use App\Enums\AccountRecoveryRequestReason;

final readonly class AccountRecoveryRequestOutcome
{
    public const string NEUTRAL_STATUS_MESSAGE = 'If the email address matches an eligible verified Sign-in account binding, recovery instructions will follow after verification. If you cannot access this email, if messages bounce, or if the address is unverified, shared, or managed by someone else, contact chapter staff for assisted account recovery.';

    public function __construct(
        public bool $routedToAssistedHandling,
        public AccountRecoveryRequestReason $reason,
    ) {}

    public function neutralStatusMessage(): string
    {
        return self::NEUTRAL_STATUS_MESSAGE;
    }
}
