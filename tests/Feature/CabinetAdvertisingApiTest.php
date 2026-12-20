<?php

use App\Models\User;
use App\Support\Format;
use Carbon\CarbonImmutable;

test('guests cannot access the advertising APIs', function () {
    $this->getJson('/api/cabinet/advertising')->assertUnauthorized();
    $this->getJson('/api/cabinet/advertising/insights')->assertUnauthorized();
    $this->getJson('/api/cabinet/advertising/ozon-1-search')->assertUnauthorized();
});

test('the advertising API returns scoped campaigns with pagination and metrics', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();
    $other = User::factory()->create();
    $other->seller()->create(['store_name' => 'Other Store']);

    $response = $this->actingAs($user)
        ->getJson('/api/cabinet/advertising?period=month')
        ->assertOk()
        ->assertJsonCount(10, 'data')
        ->assertJsonPath('meta.total', 15)
        ->assertJsonPath('meta.current_page', 1)
        ->assertJsonPath('meta.last_page', 2)
        ->assertJsonPath('meta.per_page', 10)
        ->assertJsonPath('state.sort', 'name')
        ->assertJsonPath('state.dir', 'asc')
        ->assertJsonPath('state.filters.status', null)
        ->assertJsonPath('state.filters.type', null);

    $rows = collect($response->json('data'));
    $row = $rows->first();

    expect($row['name'])->not->toBeEmpty()
        ->and($row['account_name'])->toContain('Marketing Store')
        ->and($row['type']['key'])->toBeIn(['search', 'auto', 'banner'])
        ->and($row['status']['key'])->toBeIn(['active', 'paused'])
        ->and($row['status']['badge_class'])->toContain('inline-flex')
        ->and($row['drr_raw'])->toBeNumeric()
        ->and($row['spend_raw'])->toBeNumeric()
        ->and($row['revenue_raw'])->toBeNumeric()
        ->and($row['marketplace']['key'])->toBeIn(['ozon', 'wildberries', 'yandex_market']);

    expect(collect($response->json('data'))->every(
        fn (array $item): bool => str_contains($item['account_name'], 'Marketing Store'),
    ))->toBeTrue();

    $this->actingAs($user)
        ->getJson('/api/cabinet/advertising?period=month&per_page=10&page=2')
        ->assertOk()
        ->assertJsonCount(5, 'data')
        ->assertJsonPath('meta.current_page', 2)
        ->assertJsonPath('meta.from', 11)
        ->assertJsonPath('meta.to', 15);
});

test('the advertising API supports marketplace, status, type, search, sorting and pagination', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();

    $this->actingAs($user)
        ->getJson('/api/cabinet/advertising?period=month&marketplace=ozon')
        ->assertOk()
        ->assertJsonPath('meta.total', 6)
        ->assertJsonPath('state.marketplace', 'ozon');

    $this->actingAs($user)
        ->getJson('/api/cabinet/advertising?period=month&marketplace=yandex_market')
        ->assertOk()
        ->assertJsonPath('meta.total', 3);

    $search = $this->actingAs($user)
        ->getJson('/api/cabinet/advertising?period=month&search=search')
        ->assertOk()
        ->assertJsonCount(5, 'data')
        ->assertJsonPath('meta.total', 5);

    expect(collect($search->json('data'))->every(
        fn (array $row): bool => $row['type']['key'] === 'search',
    ))->toBeTrue();

    $all = $this->actingAs($user)
        ->getJson('/api/cabinet/advertising?period=month&per_page=500')
        ->assertOk()
        ->assertJsonCount(15, 'data');
    $allRows = collect($all->json('data'));

    $type = $allRows->first()['type']['key'];
    $typeCount = $allRows->where('type.key', $type)->count();
    $this->actingAs($user)
        ->getJson('/api/cabinet/advertising?period=month&type='.$type)
        ->assertOk()
        ->assertJsonPath('meta.total', $typeCount)
        ->assertJsonPath('state.filters.type', $type);

    $status = $allRows->first()['status']['key'];
    $statusCount = $allRows->where('status.key', $status)->count();
    $this->actingAs($user)
        ->getJson('/api/cabinet/advertising?period=month&status='.$status)
        ->assertOk()
        ->assertJsonPath('meta.total', $statusCount)
        ->assertJsonPath('state.filters.status', $status);

    $sorted = $this->actingAs($user)
        ->getJson('/api/cabinet/advertising?period=month&per_page=500&sort=spend&dir=desc')
        ->assertOk();
    $spend = array_column($sorted->json('data'), 'spend_raw');
    $sortedSpend = $spend;
    rsort($sortedSpend);

    expect($spend)->toBe($sortedSpend);

    $this->actingAs($user)
        ->getJson('/api/cabinet/advertising?period=month&per_page=10&page=99')
        ->assertOk()
        ->assertJsonPath('meta.current_page', 2)
        ->assertJsonPath('meta.last_page', 2)
        ->assertJsonPath('meta.total', 15);
});

test('the advertising insights API returns summary cards and top campaigns', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();
    $all = collect($this->actingAs($user)
        ->getJson('/api/cabinet/advertising?period=month&per_page=500')
        ->assertOk()
        ->json('data'));
    $spend = $all->sum('spend_raw');
    $revenue = $all->sum('revenue_raw');
    $drr = round($spend / $revenue * 100, 1);
    $active = $all->where('status.key', 'active')->count();

    $response = $this->actingAs($user)
        ->getJson('/api/cabinet/advertising/insights?period=month')
        ->assertOk()
        ->assertJsonCount(4, 'data.cards')
        ->assertJsonCount(3, 'data.top_campaigns')
        ->assertJsonPath('data.cards.0.key', 'spend')
        ->assertJsonPath('data.cards.0.value', Format::currency($spend))
        ->assertJsonPath('data.cards.1.key', 'revenue')
        ->assertJsonPath('data.cards.1.value', Format::currency($revenue))
        ->assertJsonPath('data.cards.2.key', 'drr')
        ->assertJsonPath('data.cards.2.value', Format::percent($drr))
        ->assertJsonPath('data.cards.3.key', 'active_campaigns')
        ->assertJsonPath('data.cards.3.value', Format::number($active));

    $top = collect($response->json('data.top_campaigns'));
    expect($top->pluck('spend_raw')->all())->toBe($top->pluck('spend_raw')->sortDesc()->values()->all())
        ->and($top->every(fn (array $campaign): bool => $campaign['ring_percent'] >= 0 && $campaign['ring_percent'] <= 100))
        ->toBeTrue();

    $yandexRows = collect($this->actingAs($user)
        ->getJson('/api/cabinet/advertising?period=month&marketplace=yandex_market&per_page=500')
        ->assertOk()
        ->json('data'));

    $this->actingAs($user)
        ->getJson('/api/cabinet/advertising/insights?period=month&marketplace=yandex_market')
        ->assertOk()
        ->assertJsonCount(3, 'data.top_campaigns')
        ->assertJsonPath('data.cards.3.value', Format::number($yandexRows->where('status.key', 'active')->count()));
});

test('the advertising campaign modal endpoint returns daily chart data', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();
    $id = $this->actingAs($user)
        ->getJson('/api/cabinet/advertising?period=month')
        ->assertOk()
        ->json('data.0.id');

    $response = $this->actingAs($user)
        ->getJson('/api/cabinet/advertising/'.$id.'?period=month')
        ->assertOk()
        ->assertJsonPath('data.id', $id)
        ->assertJsonPath('meta.period', 'month');

    expect($response->json('data.chart.spend.line'))->toStartWith('M')
        ->and($response->json('data.chart.revenue.line'))->toStartWith('M')
        ->and($response->json('data.daily.labels'))->not->toBeEmpty()
        ->and($response->json('data.daily.spend'))->toHaveCount(count($response->json('data.daily.labels')))
        ->and($response->json('data.daily.revenue'))->toHaveCount(count($response->json('data.daily.labels')));
});

test('the advertising API validates its local filters and pagination', function (array $query, string $field) {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();

    $this->actingAs($user)
        ->getJson('/api/cabinet/advertising?'.http_build_query($query))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'unknown status' => [['status' => 'archived'], 'status'],
    'unknown type' => [['type' => 'video'], 'type'],
    'unknown sort' => [['sort' => 'profit'], 'sort'],
    'unknown direction' => [['dir' => 'sideways'], 'dir'],
    'invalid page' => [['page' => 0], 'page'],
    'invalid per page' => [['per_page' => 15], 'per_page'],
    'oversized search' => [['search' => str_repeat('a', 101)], 'search'],
    'unknown marketplace' => [['marketplace' => 'amazon'], 'marketplace'],
    'unknown period' => [['period' => 'decade'], 'period'],
]);

test('the advertising campaign endpoint returns not found for an unknown campaign', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();

    $this->actingAs($user)
        ->getJson('/api/cabinet/advertising/unknown-campaign?period=month')
        ->assertNotFound();
});

test('the advertising API localizes its labels', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();

    $rows = $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->getJson('/api/cabinet/advertising?period=month&type=search')
        ->assertOk()
        ->assertJsonCount(5, 'data');

    expect($rows->json('data.0.type.label'))->toBe('Поиск')
        ->and($rows->json('data.0.status.label'))->toBeIn(['Активна', 'Пауза']);

    $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->getJson('/api/cabinet/advertising/insights?period=month')
        ->assertOk()
        ->assertJsonPath('data.cards.0.label', 'Расход')
        ->assertJsonPath('data.cards.2.label', 'ДРР')
        ->assertJsonPath('data.cards.3.label', 'Активных кампаний');
});
