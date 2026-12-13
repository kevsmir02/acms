<?php

namespace App\Actions\Pma;

use RuntimeException;

class PmaRemittanceFilingCoveragePersistenceException extends RuntimeException
{
    public function __construct(
        string $message = 'Unable to persist PMA remittance filing coverage right now. Please try again.',
    ) {
        parent::__construct($message);
    }
}
