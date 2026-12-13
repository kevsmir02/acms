<?php

namespace App\Enums;

enum MigrationReverseTransferStatus: string
{
    case BlockedPendingReconciliationAndAuthority = 'blocked_pending_reconciliation_and_authority';
    case HeldPendingReleaseAuthority = 'held_pending_release_authority';

    public function label(): string
    {
        return match ($this) {
            self::BlockedPendingReconciliationAndAuthority => 'Blocked (Requires Rehearsed Reconciliation & Release Authority)',
            self::HeldPendingReleaseAuthority => 'Held (Reconciled; Requires Explicit Release Authority)',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(
            static fn (self $status): string => $status->value,
            self::cases(),
        );
    }
}
