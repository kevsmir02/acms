<?php

namespace App\Enums;

enum ObligationProvenanceSource: string
{
    case PaperRecord = 'paper_record';
    case LegacyCurrent = 'legacy_current';
    case LegacyArchive = 'legacy_archive';

    public function label(): string
    {
        return match ($this) {
            self::PaperRecord => 'Paper Record',
            self::LegacyCurrent => 'Legacy Current',
            self::LegacyArchive => 'Legacy Archive',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(
            static fn (self $case): string => $case->value,
            self::cases(),
        );
    }
}
