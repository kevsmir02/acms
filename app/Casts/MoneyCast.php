<?php

namespace App\Casts;

use App\Support\Money\InvalidMoneyAmountException;
use App\Support\Money\Money;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/** @implements CastsAttributes<Money, Money|string|int> */
class MoneyCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Money
    {
        if ($value === null) {
            return null;
        }

        $money = Money::tryFromInput($value);

        if ($money === null) {
            throw new InvalidMoneyAmountException(sprintf('Attribute "%s" does not contain a valid exact monetary value.', $key));
        }

        return $money;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        $money = Money::tryFromInput($value);

        if ($money === null) {
            throw new InvalidMoneyAmountException(sprintf('Attribute "%s" must be a Money value or canonical decimal string.', $key));
        }

        return $money->toDecimalString();
    }
}
