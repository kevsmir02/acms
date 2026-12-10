<?php

namespace App\Support\Money;

use JsonSerializable;
use Stringable;

final readonly class MoneyTotal implements JsonSerializable, Stringable
{
    private function __construct(
        private bool $negative,
        private string $magnitude,
    ) {}

    public static function zero(): self
    {
        return new self(false, '0');
    }

    public static function fromMoney(Money $money): self
    {
        $units = $money->minorUnits();

        if ($units === 0) {
            return self::zero();
        }

        return new self($units < 0, (string) abs($units));
    }

    /** @param iterable<Money|self> $amounts */
    public static function sum(iterable $amounts): self
    {
        $total = self::zero();

        foreach ($amounts as $amount) {
            $total = $total->add($amount);
        }

        return $total;
    }

    public function add(Money|self $other): self
    {
        $operand = $other instanceof self ? $other : self::fromMoney($other);

        if ($operand->isZero()) {
            return $this;
        }

        if ($this->isZero()) {
            return $operand;
        }

        if ($this->negative === $operand->negative) {
            return new self(
                $this->negative,
                self::addMagnitudes($this->magnitude, $operand->magnitude),
            );
        }

        $comparison = self::compareMagnitudes($this->magnitude, $operand->magnitude);

        if ($comparison === 0) {
            return self::zero();
        }

        if ($comparison > 0) {
            return new self(
                $this->negative,
                self::subtractMagnitudes($this->magnitude, $operand->magnitude),
            );
        }

        return new self(
            $operand->negative,
            self::subtractMagnitudes($operand->magnitude, $this->magnitude),
        );
    }

    public function subtract(Money|self $other): self
    {
        $operand = $other instanceof self ? $other : self::fromMoney($other);

        return $this->add($operand->negate());
    }

    public function abs(): self
    {
        return $this->negative ? new self(false, $this->magnitude) : $this;
    }

    public function negate(): self
    {
        if ($this->magnitude === '0') {
            return $this;
        }

        return new self(! $this->negative, $this->magnitude);
    }

    public function isZero(): bool
    {
        return $this->magnitude === '0';
    }

    public function isPositive(): bool
    {
        return ! $this->negative && $this->magnitude !== '0';
    }

    public function isNegative(): bool
    {
        return $this->negative && $this->magnitude !== '0';
    }

    public function equals(Money|self $other): bool
    {
        $operand = $other instanceof self ? $other : self::fromMoney($other);

        return $this->negative === $operand->negative && $this->magnitude === $operand->magnitude;
    }

    public function toDecimalString(): string
    {
        $padded = str_pad($this->magnitude, 3, '0', STR_PAD_LEFT);
        $whole = substr($padded, 0, -2);
        $fraction = substr($padded, -2);

        return ($this->negative ? '-' : '').$whole.'.'.$fraction;
    }

    public function jsonSerialize(): string
    {
        return $this->toDecimalString();
    }

    public function __toString(): string
    {
        return $this->toDecimalString();
    }

    private static function compareMagnitudes(string $left, string $right): int
    {
        $lengthDiff = strlen($left) <=> strlen($right);

        if ($lengthDiff !== 0) {
            return $lengthDiff;
        }

        return strcmp($left, $right) <=> 0;
    }

    private static function addMagnitudes(string $left, string $right): string
    {
        $leftIndex = strlen($left) - 1;
        $rightIndex = strlen($right) - 1;
        $carry = 0;
        $digits = '';

        while ($leftIndex >= 0 || $rightIndex >= 0 || $carry > 0) {
            $leftDigit = $leftIndex >= 0 ? ((int) $left[$leftIndex]) : 0;
            $rightDigit = $rightIndex >= 0 ? ((int) $right[$rightIndex]) : 0;
            $sum = $leftDigit + $rightDigit + $carry;
            $digits = ($sum % 10).$digits;
            $carry = intdiv($sum, 10);
            $leftIndex--;
            $rightIndex--;
        }

        $trimmed = ltrim($digits, '0');

        return $trimmed === '' ? '0' : $trimmed;
    }

    private static function subtractMagnitudes(string $larger, string $smaller): string
    {
        $largerIndex = strlen($larger) - 1;
        $smallerIndex = strlen($smaller) - 1;
        $borrow = 0;
        $digits = '';

        while ($largerIndex >= 0) {
            $top = ((int) $larger[$largerIndex]) - $borrow;
            $bottom = $smallerIndex >= 0 ? ((int) $smaller[$smallerIndex]) : 0;

            if ($top < $bottom) {
                $top += 10;
                $borrow = 1;
            } else {
                $borrow = 0;
            }

            $digits = ($top - $bottom).$digits;
            $largerIndex--;
            $smallerIndex--;
        }

        $trimmed = ltrim($digits, '0');

        return $trimmed === '' ? '0' : $trimmed;
    }
}
