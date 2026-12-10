<?php

namespace App\Enums;

enum PaymentDeclineReason: string
{
    case UnreadableOrWrongProof = 'unreadable_or_wrong_proof';
    case InsufficientAmount = 'insufficient_amount';
    case MismatchOrOther = 'mismatch_or_other';

    public function label(): string
    {
        return match ($this) {
            self::UnreadableOrWrongProof => 'Unreadable or wrong proof',
            self::InsufficientAmount => 'Insufficient amount',
            self::MismatchOrOther => 'Mismatch or other',
        };
    }
}
