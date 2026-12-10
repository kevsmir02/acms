<?php

namespace App\Support\Money;

use JsonSerializable;
use Stringable;

final readonly class Money implements JsonSerializable, Stringable
{
    public const int MAX_MINOR_UNITS = 999_999_999_999;

    public const int MIN_MINOR_UNITS = -999_999_999_999;

    private function __construct(
        private int $minorUnits,
    ) {
        if ($minorUnits > self::MAX_MINOR_UNITS || $minorUnits < self::MIN_MINOR_UNITS) {
            throw new InvalidMoneyAmountException('Monetary amount exceeds the supported NUMERIC(12,2) range.');
        }
    }

    public static function zero(): self
    {
        return new self(0);
    }

    public static function fromMinorUnits(int $minorUnits): self
    {
        return new self($minorUnits);
    }

    public static function fromDecimalString(string $value): self
    {
        $trimmed = trim($value);

        if ($trimmed === '' || preg_match('/^([+-]?)(\d+)(?:\.(\d{1,2}))?$/', $trimmed, $matches) !== 1) {
            throw new InvalidMoneyAmountException('Monetary amount must be an exact decimal string with up to two decimal places.');
        }

        $sign = $matches[1] === '-' ? -1 : 1;
        $wholeDigits = ltrim($matches[2], '0');
        $wholeDigits = $wholeDigits === '' ? '0' : $wholeDigits;
        $fractionalDigits = str_pad($matches[3] ?? '', 2, '0', STR_PAD_RIGHT);

        if (strlen($wholeDigits) > 10) {
            throw new InvalidMoneyAmountException('Monetary amount exceeds the supported NUMERIC(12,2) range.');
        }

        $magnitude = ((int) $wholeDigits * 100) + (int) $fractionalDigits;

        if ($magnitude === 0) {
            return self::zero();
        }

        return new self($sign * $magnitude);
    }

    public static function tryFromInput(mixed $value): ?self
    {
        if ($value instanceof self) {
            return $value;
        }

        if (is_int($value)) {
            $stringValue = (string) $value;

            try {
                return self::fromDecimalString($stringValue);
            } catch (InvalidMoneyAmountException) {
                return null;
            }
        }

        if (! is_string($value)) {
            return null;
        }

        try {
            return self::fromDecimalString($value);
        } catch (InvalidMoneyAmountException) {
            return null;
        }
    }

    /** @param iterable<self> $amounts */
    public static function sum(iterable $amounts): self
    {
        $total = self::zero();

        foreach ($amounts as $amount) {
            $total = $total->add($amount);
        }

        return $total;
    }

    public function minorUnits(): int
    {
        return $this->minorUnits;
    }

    public function toDecimalString(): string
    {
        $sign = $this->minorUnits < 0 ? '-' : '';
        $absolute = abs($this->minorUnits);
        $whole = intdiv($absolute, 100);
        $fraction = $absolute % 100;

        return sprintf('%s%d.%02d', $sign, $whole, $fraction);
    }

    public function add(self $other): self
    {
        return new self($this->minorUnits + $other->minorUnits);
    }

    public function subtract(self $other): self
    {
        return new self($this->minorUnits - $other->minorUnits);
    }

    public function abs(): self
    {
        return new self(abs($this->minorUnits));
    }

    public function negate(): self
    {
        return new self(-$this->minorUnits);
    }

    public function isZero(): bool
    {
        return $this->minorUnits === 0;
    }

    public function isPositive(): bool
    {
        return $this->minorUnits > 0;
    }

    public function isNegative(): bool
    {
        return $this->minorUnits < 0;
    }

    public function isNonNegative(): bool
    {
        return $this->minorUnits >= 0;
    }

    public function equals(self $other): bool
    {
        return $this->minorUnits === $other->minorUnits;
    }

    public function compareTo(self $other): int
    {
        return $this->minorUnits <=> $other->minorUnits;
    }

    public function greaterThan(self $other): bool
    {
        return $this->minorUnits > $other->minorUnits;
    }

    public function greaterThanOrEqual(self $other): bool
    {
        return $this->minorUnits >= $other->minorUnits;
    }

    public function lessThan(self $other): bool
    {
        return $this->minorUnits < $other->minorUnits;
    }

    public function lessThanOrEqual(self $other): bool
    {
        return $this->minorUnits <= $other->minorUnits;
    }

    public function jsonSerialize(): string
    {
        return $this->toDecimalString();
    }

    public function __toString(): string
    {
        return $this->toDecimalString();
    }
}
