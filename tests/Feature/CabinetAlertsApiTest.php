<?php

use App\Support\Format;
use Carbon\CarbonImmutable;

test('guests cannot access the alerts APIs and counters', function () {
    $this->getJson('/api/cabinet/alerts')->assertUnauthorized();
    $this->getJson('/api/cabinet/alerts/insights')->assertUnauthorized();
    $this->postJson('/api/cabinet/alerts/stock_low|missing/resolve')->assertUnauthorized();
    $this->getJson('/api/cabinet/counters')->assertUnauthorized();
});

test('the alerts API returns operational alerts with pagination and filters', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();
    $response = $this->actingAs($user)
        ->getJson('/api/cabinet/alerts?period=year')
        ->assertOk()
        ->assertJsonCount(10, 'data')
        ->assertJsonPath('meta.current_page', 1)
        ->assertJsonPath('state.sort', 'created_at')
        ->assertJsonPath('state.dir', 'desc');

    expect($response->json('meta.total'))->toBeGreaterThan(10);

    $rows = collect($response->json('data'));
    $row = $rows->first();

    expect($row['severity']['key'])->toBeIn(['info', 'warning', 'critical'])
        ->and($row['type']['key'])->toBeIn(['stock_low', 'ad_drr', 'review_unanswered', 'price_drop', 'sync_error'])
        ->and($row['severity']['badge_class'])->toContain('inline-flex')
        ->and($row['title'])->not->toBeEmpty()
        ->and($row['description'])->not->toBeEmpty()
        ->and($row['created_at_formatted'])->not->toBeEmpty()
        ->and($row['status']['key'])->toBeIn(['open', 'resolved'])
        ->and($row['resolved'])->toBeBool();

    $all = collect($this->actingAs($user)
        ->getJson('/api/cabinet/alerts?period=year&per_page=500')
        ->assertOk()
        ->json('data'));

    $severity = $all->first()['severity']['key'];
    $severityRows = collect($this->actingAs($user)
        ->getJson('/api/cabinet/alerts?period=year&severity='.$severity.'&per_page=500')
        ->assertOk()
        ->json('data'));
    expect($severityRows)->not->toBeEmpty()
        ->and($severityRows->every(fn (array $row): bool => $row['severity']['key'] === $severity))->toBeTrue()
        ->and($severityRows)->toHaveCount($all->where('severity.key', $severity)->count());

    $type = $all->first()['type']['key'];
    $typeRows = collect($this->actingAs($user)
        ->getJson('/api/cabinet/alerts?period=year&type='.$type.'&per_page=500')
        ->assertOk()
        ->json('data'));
    expect($typeRows)->not->toBeEmpty()
        ->and($typeRows->every(fn (array $row): bool => $row['type']['key'] === $type))->toBeTrue();

    $open = collect($this->actingAs($user)
        ->getJson('/api/cabinet/alerts?period=year&status=open&per_page=500')
        ->assertOk()
        ->json('data'));
    $resolved = collect($this->actingAs($user)
        ->getJson('/api/cabinet/alerts?period=year&status=resolved&per_page=500')
        ->assertOk()
        ->json('data'));
    expect($open)->not->toBeEmpty()
        ->and($open->every(fn (array $row): bool => ! $row['resolved']))->toBeTrue()
        ->and($resolved->every(fn (array $row): bool => $row['resolved']))->toBeTrue()
        ->and($open->count() + $resolved->count())->toBe($all->count());

    $search = collect($this->actingAs($user)
        ->getJson('/api/cabinet/alerts?period=year&search=DRR&per_page=500')
        ->assertOk()
        ->json('data'));
    expect($search)->not->toBeEmpty()
        ->and($search->every(fn (array $row): bool => $row['type']['key'] === 'ad_drr'))->toBeTrue();

    $sorted = collect($this->actingAs($user)
        ->getJson('/api/cabinet/alerts?period=year&per_page=500&sort=severity&dir=desc')
        ->assertOk()
        ->json('data'));
    $rank = ['info' => 0, 'warning' => 1, 'critical' => 2];
    expect($sorted->pluck('severity.key')->map(fn (string $key): int => $rank[$key])->all())
        ->toBe($sorted->pluck('severity.key')->map(fn (string $key): int => $rank[$key])->sortDesc()->values()->all());
});

test('the alerts insights API matches the alert statuses', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();
    $all = collect($this->actingAs($user)
        ->getJson('/api/cabinet/alerts?period=year&per_page=500')
        ->assertOk()
        ->json('data'));
    $open = $all->where('resolved', false);
    $critical = $open->where('severity.key', 'critical')->count();
    $warning = $open->where('severity.key', 'warning')->count();
    $resolved = $all->where('resolved', true)->count();

    $this->actingAs($user)
        ->getJson('/api/cabinet/alerts/insights?period=year')
        ->assertOk()
        ->assertJsonCount(4, 'data.cards')
        ->assertJsonPath('data.cards.0.key', 'critical')
        ->assertJsonPath('data.cards.0.value', Format::number($critical))
        ->assertJsonPath('data.cards.1.key', 'warning')
        ->assertJsonPath('data.cards.1.value', Format::number($warning))
        ->assertJsonPath('data.cards.2.key', 'open')
        ->assertJsonPath('data.cards.2.value', Format::number($open->count()))
        ->assertJsonPath('data.cards.3.key', 'resolved')
        ->assertJsonPath('data.cards.3.value', Format::number($resolved));
});

test('an alert can be resolved for the demo session', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();
    $before = $this->actingAs($user)
        ->getJson('/api/cabinet/counters?period=year')
        ->assertOk()
        ->json('data.alerts');
    $alert = collect($this->actingAs($user)
        ->getJson('/api/cabinet/alerts?period=year&status=open&per_page=500')
        ->assertOk()
        ->json('data'))->first();

    expect($alert)->not->toBeNull()
        ->and($before)->toBeGreaterThan(0);

    $response = $this->actingAs($user)
        ->postJson(route('api.cabinet.alerts.resolve', ['alert' => $alert['id']]).'?period=year')
        ->assertOk()
        ->assertJsonPath('data.id', $alert['id'])
        ->assertJsonPath('data.resolved', true);

    expect($response->json('counters.alerts'))->toBe($before - 1);

    $all = collect($this->actingAs($user)
        ->getJson('/api/cabinet/alerts?period=year&per_page=500')
        ->assertOk()
        ->json('data'));
    $updated = $all->firstWhere('id', $alert['id']);

    expect($updated)->not->toBeNull()
        ->and($updated['resolved'])->toBeTrue()
        ->and($updated['status']['key'])->toBe('resolved')
        ->and($updated['resolved_at_formatted'])->not->toBeNull();

    $this->actingAs($user)
        ->getJson('/api/cabinet/alerts?period=year&status=open&per_page=500')
        ->assertOk()
        ->assertJsonPath('meta.total', $before - 1);

    $this->actingAs($user)
        ->getJson('/api/cabinet/alerts/insights?period=year')
        ->assertOk()
        ->assertJsonPath('data.cards.2.value', Format::number($before - 1));

    $this->actingAs($user)
        ->getJson('/api/cabinet/counters?period=year')
        ->assertOk()
        ->assertJsonPath('data.alerts', $before - 1);
});

test('the counters API aggregates open alerts and unanswered reviews', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();
    $alerts = $this->actingAs($user)
        ->getJson('/api/cabinet/alerts?period=year&status=open&per_page=500')
        ->assertOk()
        ->json('meta.total');
    $reviews = $this->actingAs($user)
        ->getJson('/api/cabinet/reviews?period=year&answered=unanswered&per_page=500')
        ->assertOk()
        ->json('meta.total');

    $this->actingAs($user)
        ->getJson('/api/cabinet/counters?period=year')
        ->assertOk()
        ->assertJsonPath('data.reviews', $reviews)
        ->assertJsonPath('data.alerts', $alerts)
        ->assertJsonPath('meta.period', 'year');
});

test('the alerts API validates its local filters and pagination', function (array $query, string $field) {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();

    $this->actingAs($user)
        ->getJson('/api/cabinet/alerts?'.http_build_query($query))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'unknown severity' => [['severity' => 'fatal'], 'severity'],
    'unknown type' => [['type' => 'delivery'], 'type'],
    'unknown status' => [['status' => 'closed'], 'status'],
    'unknown sort' => [['sort' => 'description'], 'sort'],
    'unknown direction' => [['dir' => 'sideways'], 'dir'],
    'invalid page' => [['page' => 0], 'page'],
    'invalid per page' => [['per_page' => 15], 'per_page'],
    'oversized search' => [['search' => str_repeat('a', 101)], 'search'],
    'unknown marketplace' => [['marketplace' => 'amazon'], 'marketplace'],
    'unknown period' => [['period' => 'decade'], 'period'],
]);

test('resolving an unknown alert returns not found', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();

    $this->actingAs($user)
        ->postJson('/api/cabinet/alerts/missing-alert/resolve?period=year')
        ->assertNotFound();
});

test('the alerts API localizes its labels', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();
    $rows = $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->getJson('/api/cabinet/alerts?period=year&per_page=500')
        ->assertOk();
    $data = collect($rows->json('data'));

    expect($data)->not->toBeEmpty()
        ->and($data->first()['severity']['label'])->toBeIn(['Информация', 'Предупреждение', 'Критично'])
        ->and($data->first()['type']['label'])->toBeIn([
            'Низкий остаток',
            'Высокий ДРР',
            'Отзывы без ответа',
            'Снижение цены',
            'Ошибка синхронизации',
        ])
        ->and($data->contains(fn (array $row): bool => preg_match('/[А-Яа-я]/u', $row['title']) === 1))->toBeTrue();

    $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->getJson('/api/cabinet/alerts/insights?period=year')
        ->assertOk()
        ->assertJsonPath('data.cards.0.label', 'Критичные')
        ->assertJsonPath('data.cards.1.label', 'Предупреждения')
        ->assertJsonPath('data.cards.2.label', 'Открытые')
        ->assertJsonPath('data.cards.3.label', 'Решённые');
});
