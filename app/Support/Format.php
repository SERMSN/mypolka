<?php

namespace App\Support;

use Carbon\CarbonInterface;
use NumberFormatter;

/**
 * Locale-aware formatting for dates, numbers, currencies and percentages.
 */
class Format
{
    public static function number(int|float $value, int $decimals = 0): string
    {
        $formatter = new NumberFormatter(app()->getLocale(), NumberFormatter::DECIMAL);
        $formatter->setAttribute(NumberFormatter::FRACTION_DIGITS, $decimals);

        return $formatter->format($value);
    }

    public static function currency(int|float|null $value, int $decimals = 0): string
    {
        if ($value === null) {
            return '—';
        }

        $formatter = new NumberFormatter(app()->getLocale(), NumberFormatter::CURRENCY);
        $formatter->setAttribute(NumberFormatter::FRACTION_DIGITS, $decimals);

        return $formatter->formatCurrency($value, 'RUB');
    }

    public static function percent(int|float|null $value, int $decimals = 1, bool $signed = false): string
    {
        if ($value === null) {
            return '—';
        }

        $formatter = new NumberFormatter(app()->getLocale(), NumberFormatter::PERCENT);
        $formatter->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, $decimals);
        $formatter->setAttribute(NumberFormatter::FRACTION_DIGITS, $decimals);

        $formatted = $formatter->format($value / 100);

        if ($signed && $value > 0) {
            $formatted = '+'.$formatted;
        }

        return $formatted;
    }

    public static function date(CarbonInterface $date): string
    {
        return $date->isoFormat('ll');
    }

    public static function dateTime(CarbonInterface $date): string
    {
        return $date->isoFormat('ll HH:mm');
    }

    public static function month(CarbonInterface $date): string
    {
        return $date->translatedFormat('M Y');
    }

    public static function shortMonth(CarbonInterface $date): string
    {
        return $date->translatedFormat('M');
    }

    public static function dayMonth(CarbonInterface $date): string
    {
        return $date->translatedFormat('j M');
    }
}
