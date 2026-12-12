<?php

namespace App\Support\Elections;

use Carbon\CarbonImmutable;
use Throwable;

class ElectionWindowParser
{
    public const string TIMEZONE = 'Asia/Manila';

    private const string LOCAL_INPUT_PATTERN = '/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})(?::(\d{2}))?$/';

    private const string ISO_WITH_TZ_PATTERN = '/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})(?::(\d{2})(?:\.\d{1,6})?)?(Z|[+-]\d{2}:\d{2})$/';

    public function parseToUtc(?string $raw): ?CarbonImmutable
    {
        if ($raw === null) {
            return null;
        }

        $value = trim($raw);

        if ($value === '') {
            return null;
        }

        if (preg_match(self::LOCAL_INPUT_PATTERN, $value, $matches) === 1) {
            $year = (int) $matches[1];
            $month = (int) $matches[2];
            $day = (int) $matches[3];
            $hour = (int) $matches[4];
            $minute = (int) $matches[5];
            $second = isset($matches[6]) ? (int) $matches[6] : 0;

            if (! checkdate($month, $day, $year) || $hour > 23 || $minute > 59 || $second > 59) {
                return null;
            }

            try {
                return CarbonImmutable::create($year, $month, $day, $hour, $minute, $second, self::TIMEZONE)->utc();
            } catch (Throwable) {
                return null;
            }
        }

        if (preg_match(self::ISO_WITH_TZ_PATTERN, $value, $matches) === 1) {
            $year = (int) $matches[1];
            $month = (int) $matches[2];
            $day = (int) $matches[3];
            $hour = (int) $matches[4];
            $minute = (int) $matches[5];
            $second = $matches[6] !== '' ? (int) $matches[6] : 0;

            if (! checkdate($month, $day, $year) || $hour > 23 || $minute > 59 || $second > 59) {
                return null;
            }

            try {
                return CarbonImmutable::parse($value)->utc();
            } catch (Throwable) {
                return null;
            }
        }

        return null;
    }

    public function formatForManilaInput(CarbonImmutable $utcTimestamp): string
    {
        return $utcTimestamp->setTimezone(self::TIMEZONE)->format('Y-m-d\TH:i');
    }
}
