<?php

namespace Tests\Unit;

use App\Support\Finance\ManilaReportMonth;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class ManilaReportMonthTest extends TestCase
{
    public function test_computes_exact_asia_manila_and_utc_boundaries_across_month_rollover(): void
    {
        $period = ManilaReportMonth::fromYearMonth('2026-06');

        $this->assertSame('2026-06', $period->monthKey());
        $this->assertSame(2026, $period->year());
        $this->assertSame(6, $period->month());
        $this->assertSame('June 2026', $period->label());
        $this->assertSame('Asia/Manila', $period->timezone());
        $this->assertSame('2026-05', $period->previousMonthKey());
        $this->assertSame('2026-07', $period->nextMonthKey());

        $this->assertSame('2026-06-01T00:00:00+08:00', $period->startsAtManila()->toIso8601String());
        $this->assertSame('2026-07-01T00:00:00+08:00', $period->endsAtExclusiveManila()->toIso8601String());

        $this->assertSame('2026-05-31T16:00:00+00:00', $period->startsAtUtc()->toIso8601String());
        $this->assertSame('2026-06-30T16:00:00+00:00', $period->endsAtExclusiveUtc()->toIso8601String());
    }

    public function test_handles_year_and_leap_year_boundaries_deterministically(): void
    {
        $december = ManilaReportMonth::fromYearMonth('2026-12');
        $this->assertSame('2026-11', $december->previousMonthKey());
        $this->assertSame('2027-01', $december->nextMonthKey());
        $this->assertSame('2026-11-30T16:00:00+00:00', $december->startsAtUtc()->toIso8601String());
        $this->assertSame('2026-12-31T16:00:00+00:00', $december->endsAtExclusiveUtc()->toIso8601String());

        $leapFebruary = ManilaReportMonth::fromYearMonth('2028-02');
        $this->assertSame('2028-01-31T16:00:00+00:00', $leapFebruary->startsAtUtc()->toIso8601String());
        $this->assertSame('2028-02-29T16:00:00+00:00', $leapFebruary->endsAtExclusiveUtc()->toIso8601String());
    }

    public function test_defaults_from_utc_instant_using_asia_manila_calendar_date(): void
    {
        $utcEndOfMay = CarbonImmutable::parse('2026-05-31 16:05:00', 'UTC');
        $period = ManilaReportMonth::fromInstant($utcEndOfMay);

        $this->assertSame('2026-06', $period->monthKey());
        $this->assertSame('June 2026', $period->label());
    }

    public function test_rejects_malformed_or_out_of_range_year_month_values(): void
    {
        foreach (['', '2026-00', '2026-13', '26-06', '2026-6', 'not-a-month', '2026-06-01'] as $invalid) {
            try {
                ManilaReportMonth::fromYearMonth($invalid);
                $this->fail("Expected InvalidArgumentException for [{$invalid}].");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
