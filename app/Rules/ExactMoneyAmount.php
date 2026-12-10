<?php

namespace App\Rules;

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

        $money = Money::tryFromInput($value);

        if ($money === null) {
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
