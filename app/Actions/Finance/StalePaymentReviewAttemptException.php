<?php

namespace App\Actions\Finance;

use RuntimeException;

class StalePaymentReviewAttemptException extends RuntimeException
{
    public static function forAttempt(): self
    {
        return new self(
            'This payment review attempt is no longer current or has already been decided. Refresh the page to review the latest state.',
        );
    }
}
