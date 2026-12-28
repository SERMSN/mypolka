<?php

use App\Models\AdCampaign;
use App\Models\AdCampaignStat;
use App\Models\Product;
use App\Models\Seller;
use App\Models\SyncRun;
use App\Models\User;
use App\Services\Ozon\OzonAdvertisingSyncService;
use App\Services\Ozon\OzonSyncDispatcher;
use App\Services\Ozon\OzonSyncRunner;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

function stage43Store(User $user, array $overrides = []): Seller
{
    return $user->stores()->create(array_merge([
        'store_name' => 'Ozon Ads Store',
        'marketplace' => 'ozon',
        'data_source' => 'ozon',
        'client_id' => '1000001',
        'api_key' => 'mock-ozon-api-key',
        'performance_client_id' => 'mock-performance@advertising.performance.ozon.ru',
        'performance_client_secret' => 'mock-performance-secret',
        'connection_status' => 'connected',
        'performance_connection_status' => 'connected',
    ], $overrides));
}

function stage43Campaign(string $id, array $overrides = []): array
{
    return array_merge([
        'id' => $id,
        'title' => 'Campaign '.$id,
        'paymentType' => 'CPC',
        'state' => 'CAMPAIGN_STATE_RUNNING',
        'advObjectType' => 'SKU',
        'fromDate' => '2026-01-01T00:00:00Z',
        'toDate' => '2027-01-01T00:00:00Z',
        'budget' => '5000000000',
        'dailyBudget' => '300000000',
        'weeklyBudget' => '2100000000',
        'placement' => 'PLACEMENT_SEARCH_AND_CATEGORY',
        'productAutopilotStrategy' => 'MAX_CLICKS',
    ], $overrides);
}

function stage43Csv(string $campaignId, array $rows): string
{
    $stream = fopen('php://temp', 'r+');
    fwrite($stream, "\xEF\xBB\xBF");
    fputcsv($stream, ['', 'Кампания по продвижению товаров № '.$campaignId.', период 2026-12-01-2026-12-31'], ';', '"', '');
    fputcsv($stream, ['Дата', 'Показы', 'Клики', 'CTR (%)', 'Расход, Р', 'Заказы', 'Выручка, Р', 'ДРР (%)'], ';', '"', '');

    foreach ($rows as $row) {
        fputcsv($stream, [
            $row['date'],
            $row['impressions'],
            $row['clicks'],
            '0,00',
            number_format($row['spend'], 2, ',', ' '),
            $row['orders'],
            number_format($row['revenue'], 2, ',', ' '),
            '0,00',
        ], ';', '"', '');
    }

    rewind($stream);
    $csv = (string) stream_get_contents($stream);
    fclose($stream);

    return $csv;
}

function stage43Zip(array $csvByCampaign): string
{
    $path = tempnam(sys_get_temp_dir(), 'ozon-ad-');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);

    foreach ($csvByCampaign as $campaignId => $csv) {
        $zip->addFromString($campaignId.'.csv', $csv);
    }

    $zip->close();
    $body = (string) file_get_contents($path);
    @unlink($path);

    return $body;
}

function fakeStage43Performance(array $campaigns, string $reportBody, string $contentType): void
{
    Http::fake([
        '*/api/client/token' => Http::response([
            'access_token' => 'mock-performance-token',
            'expires_in' => 1800,
            'token_type' => 'Bearer',
        ]),
        '*/api/client/campaign*' => Http::response(['list' => $campaigns]),
        '*/api/client/statistics*' => function (Request $request) use ($reportBody, $contentType) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            if ($request->method() === 'POST' && str_ends_with($path, '/api/client/statistics')) {
                return Http::response(['UUID' => 'report-uuid', 'vendor' => false]);
            }

            if (str_ends_with($path, '/api/client/statistics/report')) {
                return Http::response($reportBody, 200, ['Content-Type' => $contentType]);
            }

            return Http::response([
                'state' => 'OK',
                'link' => '/api/client/statistics/report?UUID=report-uuid',
            ]);
        },
    ]);
}

function stage43RunAdvertising(Seller $store): SyncRun
{
    Queue::fake();
    $run = app(OzonSyncDispatcher::class)->dispatch($store, 'advertising', 'manual');
    app(OzonSyncRunner::class)->run($run, 1, 1);

    return $run->fresh();
}

test('the Ozon advertising sync stores campaigns and ZIP statistics and feeds the Advertising/Unit Economics APIs', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-25 12:00:00', 'UTC'));
    config([
        'ozon.sync.rate_limit.enabled' => false,
        'ozon.sync.types.advertising.lookback_days' => 7,
        'ozon.sync.types.advertising.poll_interval_seconds' => 0,
    ]);

    $user = User::factory()->create();
    $store = stage43Store($user);
    $cancel = stage43Campaign('900001');
    $banner = stage43Campaign('900002', [
        'title' => 'Banner campaign',
        'paymentType' => 'CPM',
        'state' => 'CAMPAIGN_STATE_INACTIVE',
        'advObjectType' => 'BANNER',
        'budget' => '1000000000',
        'dailyBudget' => '100000000',
    ]);
    $csvA = stage43Csv('900001', [
        ['date' => '2026-12-24', 'impressions' => 1000, 'clicks' => 50, 'spend' => 60.30, 'orders' => 2, 'revenue' => 300.00],
        ['date' => '2026-12-25', 'impressions' => 900, 'clicks' => 40, 'spend' => 40.20, 'orders' => 1, 'revenue' => 200.00],
    ]);
    $csvB = stage43Csv('900002', [
        ['date' => '2026-12-24', 'impressions' => 2000, 'clicks' => 20, 'spend' => 50.25, 'orders' => 1, 'revenue' => 200.00],
    ]);
    fakeStage43Performance([$cancel, $banner], stage43Zip(['900001' => $csvA, '900002' => $csvB]), 'application/zip');

    $run = stage43RunAdvertising($store);

    expect($run->status)->toBe(SyncRun::STATUS_SUCCESS)
        ->and($run->records)->toBe(5)
        ->and(AdCampaign::query()->count())->toBe(2)
        ->and(AdCampaignStat::query()->count())->toBe(3);

    $campaignA = AdCampaign::query()->where('external_campaign_id', '900001')->firstOrFail();
    $campaignB = AdCampaign::query()->where('external_campaign_id', '900002')->firstOrFail();

    expect($campaignA->type)->toBe('sku')
        ->and($campaignA->raw_type)->toBe('SKU')
        ->and($campaignA->status)->toBe('active')
        ->and($campaignA->raw_status)->toBe('CAMPAIGN_STATE_RUNNING')
        ->and($campaignA->payment_type)->toBe('CPC')
        ->and((float) $campaignA->budget)->toBe(5000.0)
        ->and((float) $campaignA->daily_budget)->toBe(300.0)
        ->and($campaignB->type)->toBe('banner')
        ->and($campaignB->status)->toBe('inactive')
        ->and($campaignB->payment_type)->toBe('CPM');

    $this->actingAs($user)
        ->getJson('/api/cabinet/advertising?period=month&per_page=500')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.total', 2);

    $rows = collect($this->actingAs($user)
        ->getJson('/api/cabinet/advertising?period=month&per_page=500')
        ->assertOk()
        ->json('data'));
    $rowA = $rows->firstWhere('id', '900001');

    expect($rowA['type']['key'])->toBe('sku')
        ->and($rowA['type']['label'])->toBe('Product campaign')
        ->and($rowA['status']['key'])->toBe('active')
        ->and($rowA['spend_raw'])->toBe(100.5)
        ->and($rowA['revenue_raw'])->toEqual(500.0)
        ->and($rowA['payment_type'])->toBe('CPC')
        ->and($rowA['budget_raw'])->toEqual(5000.0);

    $insights = $this->actingAs($user)
        ->getJson('/api/cabinet/advertising/insights?period=month')
        ->assertOk()
        ->assertJsonPath('data.cards.0.value', Format::currency(150.75))
        ->assertJsonPath('data.cards.1.value', Format::currency(700))
        ->assertJsonPath('data.cards.3.value', Format::number(1))
        ->assertJsonCount(2, 'data.top_campaigns')
        ->assertJsonPath('data.notice', null);

    expect($insights->json('data.cards.2.key'))->toBe('drr');

    Product::query()->create([
        'seller_id' => $store->id,
        'marketplace' => 'ozon',
        'external_product_id' => 'stage43-product',
        'offer_id' => 'ADS-1',
        'sku' => 'ADS-1',
        'name' => 'Stage 4.3 Product',
        'price' => 1000,
        'currency' => 'RUB',
        'stock_available' => 10,
        'status' => 'active',
        'is_present' => true,
        'archived' => false,
        'has_photo' => true,
    ]);

    $order = $store->orders()->create([
        'order_number' => 'stage43-posting',
        'customer_name' => 'Stage 4.3 Customer',
        'marketplace' => 'ozon',
        'status' => 'delivered',
        'total' => 1000,
        'items_count' => 1,
        'ordered_at' => CarbonImmutable::parse('2026-12-24 12:00:00'),
    ]);
    $order->items()->create([
        'product_name' => 'Stage 4.3 Product',
        'sku' => 'ADS-1',
        'quantity' => 1,
        'price' => 1000,
    ]);

    $overview = $this->actingAs($user)
        ->getJson('/api/cabinet/overview?period=month')
        ->assertOk();

    expect($overview->json('data.ads.spend_raw'))->toBe(150.75);

    $unit = $this->actingAs($user)
        ->getJson('/api/cabinet/unit-economics/insights?period=month')
        ->assertOk();
    $adsPart = collect($unit->json('data.structure'))->firstWhere('key', 'ads');

    expect($adsPart['amount_raw'])->toBe(150.75)
        ->and($adsPart['amount'])->toBe(Format::currency(150.75));

    $unitRows = $this->actingAs($user)
        ->getJson('/api/cabinet/unit-economics?period=month')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    expect($unitRows->json('data.0.sku'))->toBe('ADS-1')
        ->and($unitRows->json('data.0.drr_raw'))->toBe(15.1);

    $second = stage43RunAdvertising($store);

    expect($second->status)->toBe(SyncRun::STATUS_SUCCESS)
        ->and(AdCampaign::query()->count())->toBe(2)
        ->and(AdCampaignStat::query()->count())->toBe(3);

    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && str_ends_with((string) parse_url($request->url(), PHP_URL_PATH), '/api/client/statistics')
        && $request->data()['campaigns'] === ['900001', '900002']
        && $request->data()['groupBy'] === 'DATE');
    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
        && str_contains($request->url(), '/api/client/statistics/report?UUID=report-uuid'));
});

test('the Ozon advertising report parser ignores rows without a valid date', function () {
    $csv = stage43Csv('900001', [
        ['date' => 'Итого', 'impressions' => 0, 'clicks' => 0, 'spend' => 0.0, 'orders' => 0, 'revenue' => 0.0],
    ]);

    $rows = app(\App\Services\Ozon\OzonPerformanceReportParser::class)->parseCsv($csv);

    expect($rows)->toBe([]);
});

test('the Ozon advertising sync parses a single-campaign CSV report', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-25 12:00:00', 'UTC'));
    config([
        'ozon.sync.rate_limit.enabled' => false,
        'ozon.sync.types.advertising.lookback_days' => 7,
        'ozon.sync.types.advertising.poll_interval_seconds' => 0,
    ]);

    $user = User::factory()->create();
    $store = stage43Store($user);
    $campaign = stage43Campaign('910001');
    $csv = stage43Csv('910001', [
        ['date' => '2026-12-24', 'impressions' => 500, 'clicks' => 25, 'spend' => 12.50, 'orders' => 1, 'revenue' => 80.00],
    ]);
    fakeStage43Performance([$campaign], $csv, 'text/csv; charset=utf-8');

    $run = stage43RunAdvertising($store);

    expect($run->status)->toBe(SyncRun::STATUS_SUCCESS)
        ->and(AdCampaign::query()->count())->toBe(1)
        ->and(AdCampaignStat::query()->count())->toBe(1)
        ->and((float) AdCampaignStat::query()->firstOrFail()->spend)->toBe(12.5);
});

test('Ozon advertising report ranges never exceed the configured report window', function () {
    $chunks = OzonAdvertisingSyncService::reportChunks(
        CarbonImmutable::parse('2026-01-01'),
        CarbonImmutable::parse('2026-04-30'),
    );

    expect($chunks)->toHaveCount(2)
        ->and($chunks[0][0]->toDateString())->toBe('2026-01-01')
        ->and($chunks[0][1]->toDateString())->toBe('2026-03-03')
        ->and($chunks[1][0]->toDateString())->toBe('2026-03-04')
        ->and($chunks[1][1]->toDateString())->toBe('2026-04-30');

    foreach ($chunks as [$from, $to]) {
        expect($from->diffInDays($to))->toBeLessThanOrEqual(61);
    }
});

test('an Ozon store without Performance credentials keeps Advertising empty and is not scheduled', function () {
    $user = User::factory()->create();
    $store = stage43Store($user, [
        'performance_client_id' => null,
        'performance_client_secret' => null,
        'performance_connection_status' => 'unchecked',
    ]);

    foreach (['catalog', 'prices', 'stocks', 'orders', 'returns', 'finance'] as $type) {
        $run = SyncRun::query()->create([
            'seller_id' => $store->id,
            'marketplace' => 'ozon',
            'type' => $type,
            'mode' => 'initial',
            'status' => SyncRun::STATUS_SUCCESS,
            'records' => 1,
            'started_at' => now(),
            'finished_at' => now(),
        ]);
        $run->forceFill(['created_at' => now()])->save();
    }

    Queue::fake();
    $this->artisan('ozon:sync-dispatch')->assertSuccessful();

    $this->actingAs($user)
        ->getJson('/api/cabinet/advertising?period=month')
        ->assertOk()
        ->assertJsonCount(0, 'data');

    $this->actingAs($user)
        ->getJson('/api/cabinet/advertising/insights?period=month')
        ->assertOk()
        ->assertJsonPath('data.cards.0.value', Format::currency(0))
        ->assertJsonPath('data.notice', __('mypolka.cabinet.advertising.notice.empty'));

    expect(SyncRun::query()->where('seller_id', $store->id)->where('type', 'advertising')->exists())->toBeFalse();
});

test('the Ozon scheduler dispatches advertising when Performance credentials exist', function () {
    Queue::fake();
    $user = User::factory()->create();
    $store = stage43Store($user);

    foreach (['catalog', 'prices', 'stocks', 'orders', 'returns', 'finance'] as $type) {
        $run = SyncRun::query()->create([
            'seller_id' => $store->id,
            'marketplace' => 'ozon',
            'type' => $type,
            'mode' => 'initial',
            'status' => SyncRun::STATUS_SUCCESS,
            'records' => 1,
            'started_at' => now(),
            'finished_at' => now(),
        ]);
        $run->forceFill(['created_at' => now()])->save();
    }

    $this->artisan('ozon:sync-dispatch')->assertSuccessful();

    $advertising = SyncRun::query()
        ->where('seller_id', $store->id)
        ->where('type', 'advertising')
        ->first();

    expect($advertising)->not->toBeNull()
        ->and($advertising->status)->toBe(SyncRun::STATUS_QUEUED);
});

test('Ozon advertising labels are localized', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-25 12:00:00', 'UTC'));
    config([
        'ozon.sync.rate_limit.enabled' => false,
        'ozon.sync.types.advertising.lookback_days' => 7,
        'ozon.sync.types.advertising.poll_interval_seconds' => 0,
    ]);

    $user = User::factory()->create();
    $store = stage43Store($user);
    $campaign = stage43Campaign('920001');
    $csv = stage43Csv('920001', [
        ['date' => '2026-12-24', 'impressions' => 500, 'clicks' => 25, 'spend' => 12.50, 'orders' => 1, 'revenue' => 80.00],
    ]);
    fakeStage43Performance([$campaign], $csv, 'text/csv; charset=utf-8');
    stage43RunAdvertising($store);

    $row = $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->getJson('/api/cabinet/advertising?period=month')
        ->assertOk()
        ->json('data.0');

    expect($row['type']['label'])->toBe('Товарная кампания')
        ->and($row['status']['label'])->toBe('Активна');
});
