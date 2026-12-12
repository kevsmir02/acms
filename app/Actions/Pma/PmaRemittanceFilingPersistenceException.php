<?php

namespace App\Actions\Pma;

use RuntimeException;

class PmaRemittanceFilingPersistenceException extends RuntimeException
{
    public function __construct(
        string $message = 'Failed to persist PMA remittance filing evidence.',
    ) {
        parent::__construct($message);
    }
}
