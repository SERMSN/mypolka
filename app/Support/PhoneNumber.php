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

        $countries = collect(config('phone.countries', []))
            ->sortByDesc(fn (array $country): int => strlen((string) $country['dial']));

        foreach ($countries as $country) {
            $dial = (string) $country['dial'];

            if (! str_starts_with($normalized, $dial)) {
                continue;
            }

            $national = substr($normalized, strlen($dial));

            if (strlen($national) !== (int) $country['digits']) {
                continue;
            }

            $parts = [];
            $offset = 0;

            foreach ($country['groups'] as $size) {
                $parts[] = substr($national, $offset, (int) $size);
                $offset += (int) $size;
            }

            $separators = count($parts) >= 4 ? [' ', '-', '-'] : [' ', '-'];
            $formatted = collect($parts)
                ->map(fn (string $part, int $index): string => $index === 0
                    ? $part
                    : ($separators[$index - 1] ?? ' ').$part)
                ->implode('');

            return '+'.$dial.' '.$formatted;
        }

        return $normalized;
    }
}
