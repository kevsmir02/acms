<?php

namespace App\Actions\Accounts;

use RuntimeException;

class InvalidAccountActivationTokenException extends RuntimeException
{
    public static function generic(): self
    {
        return new self(
            'This account activation link is invalid, expired, or has already been used. Contact chapter staff for a verified activation handoff.',
        );
    }
}
