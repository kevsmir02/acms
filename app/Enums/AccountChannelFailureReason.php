<?php

namespace App\Enums;

enum AccountChannelFailureReason: string
{
    case MissingEmail = 'missing_email';
    case SharedEmail = 'shared_email';
    case ThirdPartyManagedEmail = 'third_party_managed_email';
    case InaccessibleEmail = 'inaccessible_email';

    public function channelOwnership(): AccountContactChannelOwnership
    {
        return match ($this) {
            self::MissingEmail => AccountContactChannelOwnership::Unverified,
            self::SharedEmail => AccountContactChannelOwnership::Shared,
            self::ThirdPartyManagedEmail => AccountContactChannelOwnership::ThirdPartyManaged,
            self::InaccessibleEmail => AccountContactChannelOwnership::Unverified,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::MissingEmail => 'No member email address on record',
            self::SharedEmail => 'Email address shared with another member',
            self::ThirdPartyManagedEmail => 'Secretary- or third-party-managed email',
            self::InaccessibleEmail => 'Email address bounced or inaccessible',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $reason): array => [
                'value' => $reason->value,
                'label' => $reason->label(),
            ],
            self::cases(),
        );
    }
}
