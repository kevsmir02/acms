<?php

namespace Tests\Unit;

use App\Rules\ExactMoneyAmount;
use App\Support\Money\InvalidMoneyAmountException;
use App\Support\Money\Money;
use App\Support\Money\MoneyTotal;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class MoneyTest extends TestCase
{
    public function test_exact_decimal_parsing_and_canonical_string_serialization_preserve_centavos(): void
    {
        $this->assertSame(0, Money::zero()->minorUnits());
        $this->assertSame('0.00', Money::zero()->toDecimalString());

        $this->assertSame(290000, Money::fromDecimalString('2900')->minorUnits());
        $this->assertSame('2900.00', Money::fromDecimalString('2900')->toDecimalString());

        $this->assertSame(290050, Money::fromDecimalString(' 2900.5 ')->minorUnits());
        $this->assertSame('2900.50', Money::fromDecimalString(' 2900.5 ')->toDecimalString());

        $this->assertSame(5, Money::fromDecimalString('0.05')->minorUnits());
        $this->assertSame('0.05', Money::fromDecimalString('0.05')->toDecimalString());

        $this->assertSame(-15025, Money::fromDecimalString('-150.25')->minorUnits());
        $this->assertSame('-150.25', Money::fromDecimalString('-150.25')->toDecimalString());

        $this->assertSame(0, Money::fromDecimalString('-0.00')->minorUnits());
        $this->assertSame('0.00', Money::fromDecimalString('-0.00')->toDecimalString());

        $max = Money::fromDecimalString('9999999999.99');
        $this->assertSame(999999999999, $max->minorUnits());
        $this->assertSame('9999999999.99', $max->toDecimalString());
        $this->assertSame('"9999999999.99"', json_encode($max));
    }

    public function test_exact_arithmetic_has_zero_floating_point_drift(): void
    {
        $sum = Money::sum([
            Money::fromDecimalString('0.10'),
            Money::fromDecimalString('0.20'),
        ]);
        $this->assertSame('0.30', $sum->toDecimalString());

        $duesTotal = Money::sum([
            Money::fromDecimalString('1500.10'),
            Money::fromDecimalString('900.20'),
            Money::fromDecimalString('500.05'),
            Money::fromDecimalString('349.65'),
        ]);
        $this->assertSame('3250.00', $duesTotal->toDecimalString());

        $delta = Money::fromDecimalString('19.99')->subtract(Money::fromDecimalString('19.98'));
        $this->assertSame('0.01', $delta->toDecimalString());

        $negativeDelta = Money::fromDecimalString('10.00')->subtract(Money::fromDecimalString('10.05'));
        $this->assertSame('-0.05', $negativeDelta->toDecimalString());
        $this->assertTrue($negativeDelta->isNegative());
        $this->assertFalse($negativeDelta->isNonNegative());
        $this->assertSame('0.05', $negativeDelta->abs()->toDecimalString());
    }

    public function test_comparisons_and_predicates_work_deterministically(): void
    {
        $a = Money::fromDecimalString('100.00');
        $b = Money::fromDecimalString('100.00');
        $c = Money::fromDecimalString('100.01');

        $this->assertTrue($a->equals($b));
        $this->assertFalse($a->equals($c));
        $this->assertSame(0, $a->compareTo($b));
        $this->assertSame(-1, $a->compareTo($c));
        $this->assertSame(1, $c->compareTo($a));
        $this->assertTrue($c->greaterThan($a));
        $this->assertTrue($a->lessThan($c));
        $this->assertTrue(Money::zero()->isZero());
        $this->assertTrue(Money::zero()->isNonNegative());
        $this->assertFalse(Money::zero()->isPositive());
        $this->assertTrue($a->isPositive());
    }

    public function test_malformed_high_precision_or_out_of_range_amounts_are_rejected(): void
    {
        $invalidInputs = [
            '',
            '   ',
            'abc',
            '1,500.00',
            '10.005',
            '1e2',
            '1.5e2',
            '.50',
            '10.',
            '10000000000.00',
            '-10000000000.00',
            'PHP 100.00',
        ];

        foreach ($invalidInputs as $input) {
            try {
                Money::fromDecimalString($input);
                $this->fail(sprintf('Expected InvalidMoneyAmountException for "%s".', $input));
            } catch (InvalidMoneyAmountException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_try_from_input_rejects_php_floats_and_accepts_canonical_strings_or_integers(): void
    {
        $this->assertNull(Money::tryFromInput(0.1 + 0.2));
        $this->assertNull(Money::tryFromInput(100.5));
        $this->assertNull(Money::tryFromInput(null));
        $this->assertNull(Money::tryFromInput(['100.00']));

        $fromInt = Money::tryFromInput(2900);
        $this->assertNotNull($fromInt);
        $this->assertSame('2900.00', $fromInt->toDecimalString());

        $fromString = Money::tryFromInput('2900.25');
        $this->assertNotNull($fromString);
        $this->assertSame('2900.25', $fromString->toDecimalString());
    }

    public function test_addition_and_subtraction_reject_numeric_12_2_overflow(): void
    {
        $max = Money::fromDecimalString('9999999999.99');

        $this->expectException(InvalidMoneyAmountException::class);

        $max->add(Money::fromDecimalString('0.01'));
    }

    public function test_exact_money_amount_validation_rule_enforces_scale_range_and_non_float_inputs(): void
    {
        $valid = Validator::make(
            ['amount' => '2900.75'],
            ['amount' => ['required', new ExactMoneyAmount]],
        );
        $this->assertFalse($valid->fails());

        $zeroAllowed = Validator::make(
            ['amount' => '0.00'],
            ['amount' => ['required', new ExactMoneyAmount(allowZero: true)]],
        );
        $this->assertFalse($zeroAllowed->fails());

        $zeroDisallowed = Validator::make(
            ['amount' => '0.00'],
            ['amount' => ['required', new ExactMoneyAmount(allowZero: false)]],
        );
        $this->assertTrue($zeroDisallowed->fails());

        foreach ([0.3, -1.0, '-0.01', '10.125', '1e3', '1,000.00', '10000000000.00'] as $badValue) {
            $validator = Validator::make(
                ['amount' => $badValue],
                ['amount' => ['required', new ExactMoneyAmount]],
            );
            $this->assertTrue($validator->fails(), sprintf('Expected validation failure for %s', var_export($badValue, true)));
        }

        $overflowValidator = Validator::make(
            ['amount' => '10000000000.00'],
            ['amount' => ['required', new ExactMoneyAmount]],
        );
        $this->assertTrue($overflowValidator->fails());
        $this->assertStringContainsString('NUMERIC(12,2)', (string) $overflowValidator->errors()->first('amount'));

        $syntaxValidator = Validator::make(
            ['amount' => '10.125'],
            ['amount' => ['required', new ExactMoneyAmount]],
        );
        $this->assertTrue($syntaxValidator->fails());
        $this->assertStringNotContainsString('NUMERIC(12,2)', (string) $syntaxValidator->errors()->first('amount'));
    }

    public function test_money_total_accumulates_arbitrary_precision_aggregates_above_numeric_12_2_ceiling(): void
    {
        $max = Money::fromDecimalString('9999999999.99');
        $zero = MoneyTotal::zero();

        $this->assertTrue($zero->isZero());
        $this->assertFalse($zero->isPositive());
        $this->assertFalse($zero->isNegative());
        $this->assertSame('0.00', $zero->toDecimalString());
        $this->assertTrue($zero->equals(Money::zero()));

        $doubleMax = MoneyTotal::sum([$max, $max]);
        $this->assertSame('19999999999.98', $doubleMax->toDecimalString());
        $this->assertSame('"19999999999.98"', json_encode($doubleMax));
        $this->assertSame('19999999999.98', (string) $doubleMax);
        $this->assertTrue($doubleMax->isPositive());
        $this->assertFalse($doubleMax->isZero());
        $this->assertFalse($doubleMax->isNegative());

        $triplePlusCents = $doubleMax
            ->add($max)
            ->add(Money::fromDecimalString('0.03'));
        $this->assertSame('30000000000.00', $triplePlusCents->toDecimalString());

        $negativeVariance = MoneyTotal::fromMoney(Money::fromDecimalString('1000.00'))
            ->subtract($doubleMax);
        $this->assertTrue($negativeVariance->isNegative());
        $this->assertSame('-19999998999.98', $negativeVariance->toDecimalString());
        $this->assertSame('19999998999.98', $negativeVariance->abs()->toDecimalString());

        $cancelled = $doubleMax
            ->subtract($max)
            ->subtract($max);
        $this->assertTrue($cancelled->isZero());
        $this->assertSame('0.00', $cancelled->toDecimalString());
        $this->assertTrue($cancelled->equals(MoneyTotal::zero()));
        $this->assertTrue($cancelled->equals(Money::zero()));

        $fromSingle = MoneyTotal::fromMoney(Money::fromDecimalString('2900.50'));
        $this->assertTrue($fromSingle->equals(Money::fromDecimalString('2900.50')));
        $this->assertFalse($fromSingle->equals(Money::fromDecimalString('2900.51')));
        $this->assertTrue(MoneyTotal::sum([$fromSingle, Money::fromDecimalString('0.50')])->equals(Money::fromDecimalString('2901.00')));
    }
}
