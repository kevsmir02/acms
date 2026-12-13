<?php

namespace App\Actions\Accounts;

use RuntimeException;

class InvalidAccountRecoveryTokenException extends RuntimeException
{
    public static function generic(): self
    {
        return new self('This account recovery link is invalid, expired, or has already been used.');
    }
}
