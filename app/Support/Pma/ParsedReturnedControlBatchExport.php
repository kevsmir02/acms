<?php

namespace App\Support\Pma;

use App\Enums\ReturnedControlBatchSourceFormat;

readonly class ParsedReturnedControlBatchExport
{
    /**
     * @param  list<string>  $tabs
     * @param  list<ParsedReturnedControlBatchRow>  $rows
     */
    public function __construct(
        public ReturnedControlBatchSourceFormat $format,
        public ?string $exportLabel,
        public array $tabs,
        public array $rows,
        public string $sourceSha256,
        public int $sourceSizeBytes,
    ) {}
}
