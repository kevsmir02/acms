<?php

namespace App\Support\Finance;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

final readonly class ManilaReportMonth
{
    public const string TIMEZONE = 'Asia/Manila';

    public const string YEAR_MONTH_REGEX = '/^\d{4}-(0[1-9]|1[0-2])$/';

    private function __construct(
        private int $year,
        private int $month,
        private CarbonImmutable $startsAtManila,
        private CarbonImmutable $endsAtExclusiveManila,
    ) {}

    public static function fromYearMonth(string $yearMonth): self
    {
        $trimmed = trim($yearMonth);

        if (preg_match(self::YEAR_MONTH_REGEX, $trimmed) !== 1) {
            throw new InvalidArgumentException('Report period must use YYYY-MM format.');
        }

        [$yearPart, $monthPart] = explode('-', $trimmed);
        $year = (int) $yearPart;
        $month = (int) $monthPart;

        $startsAtManila = CarbonImmutable::create($year, $month, 1, 0, 0, 0, self::TIMEZONE);
        $endsAtExclusiveManila = $startsAtManila->addMonth();

        return new self($year, $month, $startsAtManila, $endsAtExclusiveManila);
    }

    public static function fromInstant(CarbonImmutable $instant): self
    {
        $manila = $instant->setTimezone(self::TIMEZONE);

        return self::fromYearMonth($manila->format('Y-m'));
    }

    public static function current(): self
    {
        return self::fromInstant(CarbonImmutable::now('UTC'));
    }

    public static function formatManilaTimestamp(?CarbonImmutable $instant): ?string
    {
        if ($instant === null) {
            return null;
        }

        return $instant->setTimezone(self::TIMEZONE)->format('Y-m-d H:i:s P');
    }

    public function year(): int
    {
        return $this->year;
    }

    public function month(): int
    {
        return $this->month;
    }

    public function monthKey(): string
    {
        return sprintf('%04d-%02d', $this->year, $this->month);
    }

    public function label(): string
    {
        return $this->startsAtManila->format('F Y');
    }

    public function timezone(): string
    {
        return self::TIMEZONE;
    }

    public function previousMonthKey(): string
    {
        return $this->startsAtManila->subMonth()->format('Y-m');
    }

    public function nextMonthKey(): string
    {
        return $this->startsAtManila->addMonth()->format('Y-m');
    }

    public function startsAtManila(): CarbonImmutable
    {
        return $this->startsAtManila;
    }

    public function endsAtExclusiveManila(): CarbonImmutable
    {
        return $this->endsAtExclusiveManila;
    }

    public function startsAtUtc(): CarbonImmutable
    {
        return $this->startsAtManila->utc();
    }

    public function endsAtExclusiveUtc(): CarbonImmutable
    {
        return $this->endsAtExclusiveManila->utc();
    }

    public function startsAtUtcIso(): string
    {
        return $this->startsAtUtc()->toIso8601String();
    }

    public function endsAtExclusiveUtcIso(): string
    {
        return $this->endsAtExclusiveUtc()->toIso8601String();
    }

    /**
     * @return array{
     *     month: string,
     *     year: int,
     *     monthNumber: int,
     *     label: string,
     *     previousMonth: string,
     *     nextMonth: string,
     *     timezone: string,
     *     startsAtManila: string,
     *     endsAtExclusiveManila: string,
     *     startsAtUtc: string,
     *     endsAtExclusiveUtc: string,
     *     generatedAtUtc: string,
     *     generatedAtManila: string,
     * }
     */
    public function toArray(?CarbonImmutable $generatedAt = null): array
    {
        $generated = ($generatedAt ?? CarbonImmutable::now('UTC'))->utc();

        return [
            'month' => $this->monthKey(),
            'year' => $this->year,
            'monthNumber' => $this->month,
            'label' => $this->label(),
            'previousMonth' => $this->previousMonthKey(),
            'nextMonth' => $this->nextMonthKey(),
            'timezone' => self::TIMEZONE,
            'startsAtManila' => $this->startsAtManila->format('Y-m-d H:i:s P'),
            'endsAtExclusiveManila' => $this->endsAtExclusiveManila->format('Y-m-d H:i:s P'),
            'startsAtUtc' => $this->startsAtUtcIso(),
            'endsAtExclusiveUtc' => $this->endsAtExclusiveUtcIso(),
            'generatedAtUtc' => $generated->toIso8601String(),
            'generatedAtManila' => $generated->setTimezone(self::TIMEZONE)->format('Y-m-d H:i:s P'),
        ];
    }
}
