<?php

use App\Support\Cabinet\CabinetPeriod;
use Carbon\CarbonImmutable;

test('cabinet periods expose the configured order and fall back to a month', function () {
    expect(CabinetPeriod::values())->toBe(['1d', '7d', '14d', 'month', 'quarter', '90d', 'year'])
        ->and(CabinetPeriod::fromValue(null))->toBe(CabinetPeriod::Month)
        ->and(CabinetPeriod::fromValue('unknown'))->toBe(CabinetPeriod::Month)
        ->and(CabinetPeriod::fromValue('quarter'))->toBe(CabinetPeriod::Quarter);
});

test('cabinet periods resolve rolling and calendar date ranges', function () {
    $now = CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC');

    $ranges = collect(CabinetPeriod::cases())->mapWithKeys(fn (CabinetPeriod $period): array => [
        $period->value => $period->range($now),
    ]);

    expect($ranges['1d'][0]->toDateString())->toBe('2026-06-15')
        ->and($ranges['1d'][1]->toDateString())->toBe('2026-06-15')
        ->and($ranges['1d'][0]->toDateTimeString())->toBe('2026-06-15 00:00:00')
        ->and($ranges['1d'][1]->toDateTimeString())->toBe('2026-06-15 23:59:59')
        ->and($ranges['7d'][0]->toDateString())->toBe('2026-06-09')
        ->and($ranges['7d'][1]->toDateString())->toBe('2026-06-15')
        ->and($ranges['14d'][0]->toDateString())->toBe('2026-06-02')
        ->and($ranges['month'][0]->toDateString())->toBe('2026-06-01')
        ->and($ranges['quarter'][0]->toDateString())->toBe('2026-04-01')
        ->and($ranges['90d'][0]->toDateString())->toBe('2026-03-18')
        ->and($ranges['year'][0]->toDateString())->toBe('2026-01-01')
        ->and($ranges['month'][1]->toDateTimeString())->toBe('2026-06-15 23:59:59');
});

test('cabinet periods compare against the equal-length previous window', function () {
    $now = CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC');

    expect(CabinetPeriod::Day->previousRange($now)[0]->toDateString())->toBe('2026-06-14')
        ->and(CabinetPeriod::Day->previousRange($now)[1]->toDateString())->toBe('2026-06-14')
        ->and(CabinetPeriod::Week7->previousRange($now)[0]->toDateString())->toBe('2026-06-02')
        ->and(CabinetPeriod::Week7->previousRange($now)[1]->toDateString())->toBe('2026-06-08')
        ->and(CabinetPeriod::Month->previousRange($now)[0]->toDateString())->toBe('2026-05-17')
        ->and(CabinetPeriod::Month->previousRange($now)[1]->toDateString())->toBe('2026-05-31')
        ->and(CabinetPeriod::Quarter->previousRange($now)[0]->toDateString())->toBe('2026-01-15')
        ->and(CabinetPeriod::Quarter->previousRange($now)[1]->toDateString())->toBe('2026-03-31');
});

test('cabinet period labels are localized', function () {
    app()->setLocale('en');
    expect(CabinetPeriod::Month->label())->toBe('1 month')
        ->and(CabinetPeriod::Quarter->label())->toBe('1 quarter')
        ->and(CabinetPeriod::Day->label())->toBe('1 day');

    app()->setLocale('ru');
    expect(CabinetPeriod::Month->label())->toBe('1 месяц')
        ->and(CabinetPeriod::Year->label())->toBe('1 год')
        ->and(CabinetPeriod::Day->label())->toBe('1 день');
});
