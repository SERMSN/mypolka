<?php

use App\Support\Format;
use Carbon\Carbon;

test('numbers, currencies, percentages and dates follow the active locale', function () {
    $normalize = fn (string $value) => str_replace(["\u{00A0}", "\u{202F}"], ' ', $value);
    $date = Carbon::parse('2026-12-15');

    app()->setLocale('en');

    expect($normalize(Format::number(1284)))->toBe('1,284')
        ->and($normalize(Format::currency(1234567)))->toBe('RUB 1,234,567')
        ->and($normalize(Format::percent(12.8)))->toBe('12.8%')
        ->and($normalize(Format::percent(12.8, 1, true)))->toBe('+12.8%')
        ->and($normalize(Format::date($date->copy()->locale('en'))))->toBe('Dec 15, 2026')
        ->and($normalize(Format::month($date->copy()->locale('en'))))->toBe('Dec 2026')
        ->and($normalize(Format::shortMonth($date->copy()->locale('en'))))->toBe('Dec');

    app()->setLocale('ru');

    expect($normalize(Format::number(1284)))->toBe('1 284')
        ->and($normalize(Format::currency(1234567)))->toBe('1 234 567 ₽')
        ->and($normalize(Format::percent(12.8)))->toBe('12,8 %')
        ->and($normalize(Format::percent(12.8, 1, true)))->toBe('+12,8 %')
        ->and($normalize(Format::date($date->copy()->locale('ru'))))->toBe('15 дек 2026 г.')
        ->and($normalize(Format::month($date->copy()->locale('ru'))))->toBe('дек 2026')
        ->and($normalize(Format::shortMonth($date->copy()->locale('ru'))))->toBe('дек');
});
