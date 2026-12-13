<?php

namespace App\Enums;

enum PaidAllocationCorrectionScope: string
{
    case MemberAllocationError = 'member_allocation_error';
    case PmaRemittanceAdjustment = 'pma_remittance_adjustment';

    public function label(): string
    {
        return match ($this) {
            self::MemberAllocationError => 'Member allocation error',
            self::PmaRemittanceAdjustment => 'PMA remittance adjustment',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::MemberAllocationError => 'Corrects a member-side or verification obligation year/coverage misallocation without altering PMA remittance filing records.',
            self::PmaRemittanceAdjustment => 'Records an authorized allocation correction tied to a PMA remittance reconciliation adjustment (separate from a member allocation error).',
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

    /** @return list<array{value: string, label: string, description: string}> */
    public static function options(): array
    {
        return array_map(
            static fn (self $case): array => [
                'value' => $case->value,
                'label' => $case->label(),
                'description' => $case->description(),
            ],
            self::cases(),
        );
    }
}
