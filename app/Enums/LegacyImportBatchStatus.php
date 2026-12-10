<?php

namespace App\Enums;

enum LegacyImportBatchStatus: string
{
    case Staging = 'staging';
    case Staged = 'staged';
    case Failed = 'failed';
}
