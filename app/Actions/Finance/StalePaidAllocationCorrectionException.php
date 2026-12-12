<?php

namespace App\Actions\Finance;

use RuntimeException;

class StalePaidAllocationCorrectionException extends RuntimeException
{
    public static function forVersionMismatch(): self
    {
        return new self('This confirmed payment allocation changed while you were reviewing it. Reload the page to inspect the latest effective allocations before submitting a correction.');
    }

    public static function forIdempotencyConflict(): self
    {
        return new self('This idempotency key was already used for a different paid allocation correction payload.');
    }
}
