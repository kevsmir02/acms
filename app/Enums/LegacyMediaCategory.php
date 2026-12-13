<?php

namespace App\Enums;

enum LegacyMediaCategory: string
{
    case Proof = 'proof';
    case Portrait = 'portrait';
    case CandidateMedia = 'candidate_media';

    public function label(): string
    {
        return match ($this) {
            self::Proof => 'Payment Proof',
            self::Portrait => 'Member Portrait',
            self::CandidateMedia => 'Candidate Media',
        };
    }

    /** @return list<string> */
    public function allowedMimeTypes(): array
    {
        return match ($this) {
            self::Proof => [
                'image/jpeg',
                'image/png',
                'image/webp',
                'image/gif',
                'application/pdf',
            ],
            self::Portrait, self::CandidateMedia => [
                'image/jpeg',
                'image/png',
                'image/webp',
                'image/gif',
            ],
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(
            static fn (self $category): string => $category->value,
            self::cases(),
        );
    }
}
