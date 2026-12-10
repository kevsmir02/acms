<?php

namespace App\Enums;

enum ProductionMigrationReadiness: string
{
    case NotReady = 'not_ready';
    case Ready = 'ready';
}
