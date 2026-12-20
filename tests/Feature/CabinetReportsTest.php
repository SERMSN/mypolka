<?php

use Carbon\CarbonImmutable;

test('guests cannot access report insights or exports', function () {
    $this->getJson('/api/cabinet/reports/insights')->assertUnauthorized();
    $this->getJson('/reports/export?type=orders&format=csv')->assertUnauthorized();
});

test('the reports insights return counts for the selected period and marketplace', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();

    $response = $this->actingAs($user)
        ->getJson('/api/cabinet/reports/insights?period=month')
        ->assertOk()
        ->assertJsonPath('data.counts.orders', 2)
        ->assertJsonPath('data.counts.products', 6)
        ->assertJsonPath('state.period', 'month');

    expect($response->json('data.counts.finance'))->toBeGreaterThan(0)
        ->and($response->json('data.last_exports.orders'))->toBeNull()
        ->and($response->json('data.period_label'))->toBe('1 month')
        ->and($response->json('data.marketplace_label'))->toBe('All');

    $this->actingAs($user)
        ->getJson('/api/cabinet/reports/insights?period=month&marketplace=ozon')
        ->assertOk()
        ->assertJsonPath('data.counts.orders', 1)
        ->assertJsonPath('data.counts.products', 2)
        ->assertJsonPath('data.marketplace_label', 'Ozon');
});

test('a user can export an orders report as CSV', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();
    $response = $this->actingAs($user)
        ->get('/reports/export?type=orders&format=csv&period=month')
        ->assertOk()
        ->assertHeader('content-type', 'text/csv; charset=UTF-8')
        ->assertDownload('orders-2026-06-15.csv');

    $content = $response->streamedContent();

    expect(str_starts_with($content, "\xEF\xBB\xBF"))->toBeTrue()
        ->and($content)->toContain('Order;Status;Date;"Amount, RUB";Marketplace;Store;Customer;Items')
        ->and($content)->toContain('CAB-')
        ->and($content)->toContain('Ozon')
        ->and($content)->toContain('Cabinet Customer');

    $this->actingAs($user)
        ->getJson('/api/cabinet/reports/insights?period=month')
        ->assertOk()
        ->assertJsonPath('data.last_exports.orders', fn ($value) => is_string($value) && $value !== '');
});

test('a user can export products as XLSX with a readable worksheet', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();
    $response = $this->actingAs($user)
        ->get('/reports/export?type=products&format=xlsx&period=month')
        ->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
        ->assertDownload('products-2026-06-15.xlsx');

    $content = $response->streamedContent();
    expect(str_starts_with($content, 'PK'))->toBeTrue();

    $path = tempnam(sys_get_temp_dir(), 'report-test');
    expect($path)->not->toBeFalse();
    file_put_contents($path, $content);

    $zip = new ZipArchive;
    expect($zip->open($path))->toBeTrue();

    $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
    expect($sheet)->not->toBeFalse()
        ->and($sheet)->toContain('Nordic Mug')
        ->and($sheet)->toContain('MUG-350');

    $zip->close();
    @unlink($path);
});

test('a user can export the finance report and invalid exports are rejected', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();
    $finance = $this->actingAs($user)
        ->get('/reports/export?type=finance&format=csv&period=month')
        ->assertOk()
        ->assertDownload('finance-2026-06-15.csv');

    expect($finance->streamedContent())->toContain('Sale')->toContain('Commission');

    $this->actingAs($user)
        ->getJson('/reports/export?type=unknown&format=csv')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('type');

    $this->actingAs($user)
        ->getJson('/reports/export?type=orders&format=pdf')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('format');
});
