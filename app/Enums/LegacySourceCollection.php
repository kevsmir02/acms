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
}
