<?php

namespace App\Actions\Pma;

use RuntimeException;

class ReturnedControlNumberPersistenceException extends RuntimeException
{
    public function __construct(string $message = 'Failed to persist returned PMA control number.')
    {
        parent::__construct($message);
    }
}
