<?php

namespace App\Enums;

enum AccountContactChannelOwnership: string
{
    case VerifiedMemberOwned = 'verified_member_owned';
    case Unverified = 'unverified';
    case Shared = 'shared';
    case ThirdPartyManaged = 'third_party_managed';

    public function isPermittedForSelfService(): bool
    {
        return $this === self::VerifiedMemberOwned;
    }

    public function label(): string
    {
        return match ($this) {
            self::VerifiedMemberOwned => 'Verified member-owned channel',
            self::Unverified => 'Unverified contact',
            self::Shared => 'Shared contact',
            self::ThirdPartyManaged => 'Secretary- or third-party-managed',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $ownership): array => [
                'value' => $ownership->value,
                'label' => $ownership->label(),
            ],
            self::cases(),
        );
    }
}
