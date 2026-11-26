<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;

/**
 * Dates are stored in UTC and shown in Africa/Lusaka (CLAUDE.md section 9).
 * Calendar rules such as the repayment window use the date in Lusaka.
 */
final class LusakaTime
{
    public const TIMEZONE = 'Africa/Lusaka';

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(self::TIMEZONE)->startOfDay();
    }

    /**
     * Reads a Y-m-d calendar date as midnight in Lusaka, or null if it is not a real date.
     */
    public static function parseDate(string $date): ?CarbonImmutable
    {
        try {
            $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $date, self::TIMEZONE);
        } catch (InvalidFormatException) {
            return null;
        }

        // Carbon rolls 2026-02-30 over to 2 March, so the date must read back unchanged.
        if ($parsed === null || $parsed->format('Y-m-d') !== $date) {
            return null;
        }

        return $parsed;
    }

    /**
     * Formats a date for text, for example 25 December 2026 (BRAND_UI.md section 4).
     */
    public static function formatForText(CarbonImmutable $date): string
    {
        return $date->setTimezone(self::TIMEZONE)->format('j F Y');
    }

    // BRAND_UI.md section 4: dates in tables are DD MMM YYYY, such as 25 Dec 2026.
    public static function formatForTable(CarbonImmutable $date): string
    {
        return $date->setTimezone(self::TIMEZONE)->format('d M Y');
    }

    // A table date with the 24-hour time in Lusaka, such as 25 Dec 2026 14:30.
    public static function formatDateTimeForTable(CarbonImmutable $date): string
    {
        return $date->setTimezone(self::TIMEZONE)->format('d M Y H:i');
    }

    // A timestamp read straight from the database, which stores UTC (CLAUDE.md section 9).
    public static function parseDatabase(string $timestamp): CarbonImmutable
    {
        return CarbonImmutable::parse($timestamp, 'UTC');
    }
}
