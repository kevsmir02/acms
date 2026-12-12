<?php

namespace App\Enums;

enum LegacySourceCollection: string
{
    case Users = 'users';
    case MemberCategory = 'member_category';
    case Payments = 'payments';
    case PaymentsArchive2024 = 'payments_archive_2024';
    case UserPayments = 'user_payments';
    case UserPaymentsArchive2024 = 'user_payments_archive_2024';
    case Balance = 'balance';
    case UserBalance = 'user_balance';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(
            static fn (self $collection): string => $collection->value,
            self::cases(),
        );
    }

    public function inventoryLabel(): string
    {
        return match ($this) {
            self::Users => 'Current Member Users',
            self::MemberCategory => 'Legacy Member Categories',
            self::Payments => 'Current Fee Definitions',
            self::PaymentsArchive2024 => 'Archive 2024 Fee Definitions',
            self::UserPayments => 'Current Member Payments',
            self::UserPaymentsArchive2024 => 'Archive 2024 Member Payments',
            self::Balance => 'Historical Balance Definitions',
            self::UserBalance => 'Historical Member Balances',
        };
    }

    public function inventoryScope(): string
    {
        return match ($this) {
            self::Users => 'identity',
            self::MemberCategory => 'reference_catalog',
            self::Payments => 'current_fee_catalog',
            self::PaymentsArchive2024 => 'archive_fee_catalog',
            self::UserPayments => 'current_finance',
            self::UserPaymentsArchive2024 => 'archive_finance',
            self::Balance => 'balance_catalog',
            self::UserBalance => 'balance_finance',
        };
    }

    /** @return list<string> */
    public function expectedOperationalTargets(): array
    {
        return match ($this) {
            self::Users => ['members'],
            self::UserPayments,
            self::UserPaymentsArchive2024,
            self::UserBalance => ['obligations', 'payment_submissions', 'confirmed_payments'],
            self::MemberCategory,
            self::Payments,
            self::PaymentsArchive2024,
            self::Balance => [],
        };
    }

    public function isArchiveFinanceCollection(): bool
    {
        return in_array($this, [
            self::PaymentsArchive2024,
            self::UserPaymentsArchive2024,
        ], true);
    }

    public function isUserPaymentCollection(): bool
    {
        return in_array($this, [
            self::UserPayments,
            self::UserPaymentsArchive2024,
        ], true);
    }

    public function isFeeCatalogCollection(): bool
    {
        return in_array($this, [
            self::Payments,
            self::PaymentsArchive2024,
        ], true);
    }

    public function isBalanceCollection(): bool
    {
        return in_array($this, [
            self::Balance,
            self::UserBalance,
        ], true);
    }

    public function isPreservedCatalogCollection(): bool
    {
        return in_array($this, [
            self::MemberCategory,
            self::Payments,
            self::PaymentsArchive2024,
            self::Balance,
        ], true);
    }

    public function isChronologyRelevantCollection(): bool
    {
        return in_array($this, [
            self::UserPayments,
            self::UserPaymentsArchive2024,
            self::UserBalance,
        ], true);
    }

    /**
     * @return list<array{
     *     collection: string,
     *     label: string,
     *     scope: string,
     *     isArchiveCollection: bool,
     *     isBalanceCollection: bool,
     *     isChronologyRelevant: bool,
     *     expectedOperationalTargets: list<string>,
     * }>
     */
    public static function inventoryCatalog(): array
    {
        return array_map(
            static fn (self $collection): array => [
                'collection' => $collection->value,
                'label' => $collection->inventoryLabel(),
                'scope' => $collection->inventoryScope(),
                'isArchiveCollection' => $collection->isArchiveFinanceCollection(),
                'isBalanceCollection' => $collection->isBalanceCollection(),
                'isChronologyRelevant' => $collection->isChronologyRelevantCollection(),
                'expectedOperationalTargets' => $collection->expectedOperationalTargets(),
            ],
            self::cases(),
        );
    }
}
