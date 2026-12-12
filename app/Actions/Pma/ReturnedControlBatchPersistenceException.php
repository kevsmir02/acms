<?php

namespace App\Actions\Pma;

use RuntimeException;

class ReturnedControlBatchPersistenceException extends RuntimeException
{
    public function __construct(string $message = 'Failed to stage returned PMA control batch.')
    {
        parent::__construct($message);
    }
}
