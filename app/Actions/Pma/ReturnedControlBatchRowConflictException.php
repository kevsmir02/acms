<?php

namespace App\Actions\Pma;

use RuntimeException;

class ReturnedControlBatchRowConflictException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        public readonly string $reasonCode,
        string $message,
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }
}
