<?php

namespace App\Rules;

use App\Support\Money\InvalidMoneyAmountException;
use App\Support\Money\Money;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ExactMoneyAmount implements ValidationRule
{
    public function __construct(
        private readonly bool $allowZero = true,
        private readonly bool $allowNegative = false,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_float($value)) {
            $fail('Enter an exact monetary amount with up to two decimal places.');

            return;
        }

        if ($value instanceof Money) {
            $money = $value;
        } elseif (is_int($value) || is_string($value)) {
            $stringValue = is_int($value) ? (string) $value : $value;

            try {
                $money = Money::fromDecimalString($stringValue);
            } catch (InvalidMoneyAmountException) {
                $trimmed = trim($stringValue);

                if ($trimmed !== '' && preg_match('/^([+-]?)(\d+)(?:\.(\d{1,2}))?$/', $trimmed) === 1) {
                    $fail('Monetary amount exceeds the supported NUMERIC(12,2) range (maximum 9,999,999,999.99).');

                    return;
                }

                $fail('Enter an exact monetary amount with up to two decimal places.');

                return;
            }
        } else {
            $fail('Enter an exact monetary amount with up to two decimal places.');

            return;
        }

        if (! $this->allowNegative && $money->isNegative()) {
            $fail('Monetary amounts cannot be negative.');

            return;
        }

        if (! $this->allowZero && $money->isZero()) {
            $fail('Enter a monetary amount greater than 0.00.');
        }
    }
}
