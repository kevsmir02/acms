<?php

namespace App\Actions\Pma;

use RuntimeException;

class CogsControlNumberRequestLinkPersistenceException extends RuntimeException
{
    public function __construct(
        string $message = 'Failed to persist COGS control-number request link.',
    ) {
        parent::__construct($message);
    }
}
