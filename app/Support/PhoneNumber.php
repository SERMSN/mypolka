<?php

namespace App\Support;

final class PhoneNumber
{
    /**
     * Normalize a Russian phone input to digits (7XXXXXXXXXX when the length is unambiguous).
     */
    public static function normalize(?string $value): ?string
    {
        $digits = preg_replace('/\D+/', '', trim((string) $value));

        if ($digits === null || $digits === '') {
            return null;
        }

        if (strlen($digits) === 10) {
            $digits = '7'.$digits;
        } elseif (strlen($digits) === 11 && str_starts_with($digits, '8')) {
            $digits = '7'.substr($digits, 1);
        }

        return $digits;
    }

    public static function isValid(?string $normalized): bool
    {
        return $normalized !== null && preg_match('/^\d{10,15}$/', $normalized) === 1;
    }

    public static function format(?string $normalized): string
    {
        if ($normalized === null || $normalized === '') {
            return '';
        }

        if (preg_match('/^7(\d{3})(\d{3})(\d{2})(\d{2})$/', $normalized, $matches) === 1) {
            return sprintf('+7 %s %s-%s-%s', $matches[1], $matches[2], $matches[3], $matches[4]);
        }

        return $normalized;
    }
}
