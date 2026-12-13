<?php

namespace App\Enums;

enum HistoricalCogsEvidenceClassification: string
{
    case IssuedOriginal = 'issued_original';
    case MissingDocument = 'missing_document';
    case ConflictingNumber = 'conflicting_number';
    case CommunicationOnly = 'communication_only';

    public function label(): string
    {
        return match ($this) {
            self::IssuedOriginal => 'Issued Original',
            self::MissingDocument => 'Missing Document',
            self::ConflictingNumber => 'Conflicting Control — Held',
            self::CommunicationOnly => 'Communication-Only Evidence',
        };
    }

    public function shortDescription(): string
    {
        return match ($this) {
            self::IssuedOriginal => 'Verified preserved historical certificate PDF with immutable SHA-256 provenance.',
            self::MissingDocument => 'Historical certificate/control metadata recorded; original PDF artifact is absent (no fabricated PDF).',
            self::ConflictingNumber => 'Duplicate, blank, or invalid control number held separately from operational COGS.',
            self::CommunicationOnly => 'Historical send/dispatch metadata recorded without an original certificate file (no fabricated PDF).',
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
