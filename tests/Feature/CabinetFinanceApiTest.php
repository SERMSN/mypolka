<?php

use App\Models\User;
use App\Support\Format;
use Carbon\CarbonImmutable;

function seedFinanceCabinet(): User
{
    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Finance Store']);

    createCabinetOrder($user, [
        'marketplace' => 'ozon',
        'total' => 1000,
        'items_count' => 1,
        'ordered_at' => CarbonImmutable::parse('2026-06-10 10:00:00', 'UTC'),
    ]);
    createCabinetOrder($user, [
        'marketplace' => 'wildberries',
        'total' => 2000,
        'items_count' => 1,
        'ordered_at' => CarbonImmutable::parse('2026-06-11 10:00:00', 'UTC'),
    ]);

    return $user;
}

test('guests cannot access the finance APIs', function () {
    $this->getJson('/api/cabinet/finance')->assertUnauthorized();
    $this->getJson('/api/cabinet/finance/insights')->assertUnauthorized();
});

test('the finance API returns a paginated ledger and its insights match the ledger', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedFinanceCabinet();
    $otherUser = User::factory()->create();
    createCabinetOrder($otherUser, [
        'marketplace' => 'ozon',
        'total' => 999999,
        'ordered_at' => CarbonImmutable::parse('2026-06-10 10:00:00', 'UTC'),
    ]);

    $ledger = $this->actingAs($user)
        ->getJson('/api/cabinet/finance?period=month&per_page=500')
        ->assertOk()
        ->assertJsonCount(20, 'data')
        ->assertJsonPath('meta.total', 20)
        ->assertJsonPath('state.sort', 'date')
        ->assertJsonPath('state.dir', 'desc')
        ->assertJsonPath('state.filters.type', null)
        ->assertJsonPath('state.filters.store', null);

    $rows = collect($ledger->json('data'));
    $inflow = (float) $rows->filter(fn (array $row): bool => $row['positive'])->sum('amount_raw');
    $outflow = abs((float) $rows->filter(fn (array $row): bool => ! $row['positive'])->sum('amount_raw'));
    $payouts = abs((float) $rows->filter(fn (array $row): bool => $row['type']['key'] === 'payout')->sum('amount_raw'));

    expect($inflow)->toEqual(3000.0)
        ->and($rows->where('type.key', 'payout'))->toHaveCount(4)
        ->and($rows->where('type.key', 'sale'))->toHaveCount(4)
        ->and($rows->where('type.key', 'refund'))->toHaveCount(0);

    $sale = $rows->first(fn (array $row): bool => $row['type']['key'] === 'sale'
        && $row['store_id'] === 'ozon-1');

    expect($sale)->not->toBeNull()
        ->and($sale['amount_raw'])->toEqual(580.0)
        ->and($sale['amount'])->toBe('+'.Format::currency(580))
        ->and($sale['description'])->toBe('Sales report')
        ->and($sale['document'])->toStartWith('SALE-');

    $insights = $this->actingAs($user)
        ->getJson('/api/cabinet/finance/insights?period=month')
        ->assertOk()
        ->assertJsonCount(4, 'data.cards')
        ->assertJsonPath('data.donut.title', 'Operation structure')
        ->assertJsonPath('data.details.title', 'Top stores');

    $cards = collect($insights->json('data.cards'))->keyBy('key');
    expect($cards['inflow']['value'])->toBe(Format::currency($inflow))
        ->and($cards['outflow']['value'])->toBe(Format::currency($outflow))
        ->and($cards['payouts']['value'])->toBe(Format::currency($payouts))
        ->and($cards['operations']['value'])->toBe(Format::number($rows->count()));

    $segments = collect($insights->json('data.donut.segments'));
    expect($segments->pluck('key')->all())->toBe(['sale', 'commission', 'logistics', 'storage', 'payout']);
    expect($insights->json('data.details.items'))->not->toBeEmpty()
        ->and($insights->json('data.details.total'))->toBe($insights->json('data.donut.total'));

    foreach ($segments as $segment) {
        $expected = round(abs((float) $rows->filter(
            fn (array $row): bool => $row['type']['key'] === $segment['key'],
        )->sum('amount_raw')), 2);

        expect(round($segment['raw'], 2))->toEqual($expected);
    }
});

test('the finance API supports type, store, search, sorting and pagination', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedFinanceCabinet();

    $sales = $this->actingAs($user)
        ->getJson('/api/cabinet/finance?period=month&type=sale')
        ->assertOk()
        ->assertJsonCount(4, 'data')
        ->assertJsonPath('meta.total', 4)
        ->assertJsonPath('state.filters.type', 'sale');

    expect(collect($sales->json('data'))->every(
        fn (array $row): bool => $row['type']['key'] === 'sale',
    ))->toBeTrue();

    $this->actingAs($user)
        ->getJson('/api/cabinet/finance?period=month&store=ozon-1&type=sale')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.amount_raw', 580)
        ->assertJsonPath('data.0.store_id', 'ozon-1');

    $this->actingAs($user)
        ->getJson('/api/cabinet/finance?period=month&type=payout')
        ->assertOk()
        ->assertJsonCount(4, 'data')
        ->assertJsonPath('meta.total', 4);

    $this->actingAs($user)
        ->getJson('/api/cabinet/finance?period=month&search=Sales%20report')
        ->assertOk()
        ->assertJsonCount(4, 'data')
        ->assertJsonPath('meta.total', 4);

    $sorted = $this->actingAs($user)
        ->getJson('/api/cabinet/finance?period=month&sort=amount&dir=desc&per_page=500')
        ->assertOk()
        ->assertJsonCount(20, 'data')
        ->assertJsonPath('state.sort', 'amount')
        ->assertJsonPath('state.dir', 'desc');

    expect($sorted->json('data.0.amount_raw'))->toEqual(1100.0)
        ->and($sorted->json('data.0.type.key'))->toBe('sale');

    $this->actingAs($user)
        ->getJson('/api/cabinet/finance?period=month&per_page=10&page=2')
        ->assertOk()
        ->assertJsonCount(10, 'data')
        ->assertJsonPath('meta.current_page', 2)
        ->assertJsonPath('meta.last_page', 2)
        ->assertJsonPath('meta.total', 20)
        ->assertJsonPath('meta.from', 11)
        ->assertJsonPath('meta.to', 20);
});

test('returned orders create refund rows in the finance ledger', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedFinanceCabinet();
    createCabinetOrder($user, [
        'marketplace' => 'ozon',
        'status' => 'returned',
        'total' => 500,
        'items_count' => 1,
        'ordered_at' => CarbonImmutable::parse('2026-06-12 10:00:00', 'UTC'),
    ]);

    $refunds = $this->actingAs($user)
        ->getJson('/api/cabinet/finance?period=month&type=refund&per_page=500')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.total', 2);

    expect(collect($refunds->json('data'))->every(
        fn (array $row): bool => $row['type']['key'] === 'refund' && ! $row['positive'] && $row['amount_raw'] < 0,
    ))->toBeTrue();

    expect(collect($refunds->json('data'))->sum('amount_raw'))->toEqual(-500.0);

    $this->actingAs($user)
        ->getJson('/api/cabinet/finance?period=month&search=refund')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.total', 2);

    $insights = $this->actingAs($user)
        ->getJson('/api/cabinet/finance/insights?period=month')
        ->assertOk();

    expect(collect($insights->json('data.donut.segments'))->pluck('key'))->toContain('refund');
});

test('the finance API validates its local filters and pagination', function (array $query, string $field) {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedFinanceCabinet();

    $this->actingAs($user)
        ->getJson('/api/cabinet/finance?'.http_build_query($query))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'unknown type' => [['type' => 'bonus'], 'type'],
    'unknown store' => [['store' => 'unknown'], 'store'],
    'unknown sort' => [['sort' => 'store'], 'sort'],
    'unknown direction' => [['dir' => 'sideways'], 'dir'],
    'invalid page' => [['page' => 0], 'page'],
    'invalid per page' => [['per_page' => 15], 'per_page'],
    'oversized search' => [['search' => str_repeat('a', 101)], 'search'],
    'unknown marketplace' => [['marketplace' => 'amazon'], 'marketplace'],
]);

test('the finance API localizes its labels', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedFinanceCabinet();

    $rows = $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->getJson('/api/cabinet/finance?period=month&type=sale')
        ->assertOk();

    expect($rows->json('data.0.type.label'))->toBe('Продажа')
        ->and($rows->json('data.0.description'))->toBe('Отчёт о реализации');

    $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->getJson('/api/cabinet/finance/insights?period=month')
        ->assertOk()
        ->assertJsonPath('data.cards.0.label', 'Поступления')
        ->assertJsonPath('data.cards.1.label', 'Списания')
        ->assertJsonPath('data.cards.2.label', 'Выплаты')
        ->assertJsonPath('data.cards.3.label', 'Операций')
        ->assertJsonPath('data.donut.title', 'Структура операций')
        ->assertJsonPath('data.donut.segments.0.label', 'Продажа');
});
