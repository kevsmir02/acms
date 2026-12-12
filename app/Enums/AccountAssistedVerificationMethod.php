<?php

namespace App\Enums;

enum AccountAssistedVerificationMethod: string
{
    case InPersonIdAndRosterMatch = 'in_person_id_and_roster_match';
    case OfficialMemberCallback = 'official_member_callback';
    case SignedWrittenRequest = 'signed_written_request';

    public function label(): string
    {
        return match ($this) {
            self::InPersonIdAndRosterMatch => 'In-person government/PRC ID & roster match',
            self::OfficialMemberCallback => 'Official recorded phone/video callback to member',
            self::SignedWrittenRequest => 'Signed written member request with ID verification',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $method): array => [
                'value' => $method->value,
                'label' => $method->label(),
            ],
            self::cases(),
        );
    }
}
