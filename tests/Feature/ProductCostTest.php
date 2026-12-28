<?php

use App\Models\Product;
use App\Models\ProductCost;
use App\Models\Seller;
use App\Models\User;
use App\Support\Export\XlsxWriter;
use App\Support\Format;
use App\Support\Import\XlsxReader;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function productCostStore(): array
{
    $user = User::factory()->create();
    $store = $user->seller()->create(['store_name' => 'Cost Store']);

    createCabinetOrder($user, [
        'marketplace' => 'ozon',
        'total' => 1000,
        'items_count' => 2,
        'ordered_at' => now(),
    ], [
        ['product_name' => 'Nordic Mug', 'sku' => 'MUG-350', 'quantity' => 2, 'price' => 500],
    ]);

    return [$user, $store];
}

function productCostOzonStore(): array
{
    $user = User::factory()->create();
    $store = $user->stores()->create([
        'store_name' => 'Ozon Cost Store',
        'marketplace' => 'ozon',
        'data_source' => 'ozon',
    ]);

    Product::query()->create([
        'seller_id' => $store->id,
        'marketplace' => 'ozon',
        'external_product_id' => 'cost-mug',
        'offer_id' => 'MUG-350',
        'sku' => 'MUG-350',
        'name' => 'Nordic Mug',
        'price' => 1000,
        'currency' => 'RUB',
        'cost' => null,
        'stock_available' => 1,
        'is_present' => true,
        'archived' => false,
        'status' => 'active',
    ]);

    return [$user, $store];
}

test('a product cost can be edited inline and is used by products and prices', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-28 12:00:00', 'UTC'));

    [$user, $store] = productCostStore();

    $this->actingAs($user)
        ->patchJson('/api/cabinet/products/cost', ['sku' => 'MUG-350', 'cost' => 123.45])
        ->assertOk()
        ->assertJsonPath('data.sku', 'MUG-350')
        ->assertJsonPath('data.cost_raw', 123.45);

    $this->assertDatabaseHas('product_costs', [
        'seller_id' => $store->id,
        'sku' => 'MUG-350',
        'cost' => 123.45,
    ]);

    $products = collect($this->actingAs($user)
        ->getJson('/api/cabinet/products?period=month&marketplace=ozon')
        ->assertOk()
        ->json('data'));

    $row = $products->firstWhere('sku', 'MUG-350');

    expect($row)->not->toBeNull()
        ->and($row['cost_raw'])->toBe(123.45)
        ->and($row['cost'])->toBe(Format::currency(123.45, 2))
        ->and($row['margin'])->toBe(Format::percent(75.3, 1));

    $prices = collect($this->actingAs($user)
        ->getJson('/api/cabinet/prices?period=month&marketplace=ozon')
        ->assertOk()
        ->json('data'));

    expect($prices->firstWhere('sku', 'MUG-350')['cost_raw'])->toBe(123.45);
});

test('product cost editing requires a concrete owned store', function () {
    $user = User::factory()->create();

    $this->patchJson('/api/cabinet/products/cost', ['sku' => 'MUG-350', 'cost' => 100])
        ->assertUnauthorized();

    $this->actingAs($user)
        ->patchJson('/api/cabinet/products/cost', ['sku' => 'MUG-350', 'cost' => 100])
        ->assertStatus(409);

    [$owner] = productCostStore();
    $this->actingAs($owner)
        ->post('/stores/activate-all')
        ->assertRedirect();

    $this->actingAs($owner)
        ->patchJson('/api/cabinet/products/cost', ['sku' => 'MUG-350', 'cost' => 100])
        ->assertUnprocessable()
        ->assertJsonPath('message', __('mypolka.costs.select_store'));
});

test('an Ozon manual cost overrides the catalog cost', function () {
    [$user, $store] = productCostOzonStore();

    ProductCost::query()->create([
        'seller_id' => $store->id,
        'sku' => 'MUG-350',
        'cost' => 640,
    ]);

    $this->actingAs($user)
        ->getJson('/api/cabinet/products?period=month&marketplace=ozon')
        ->assertOk()
        ->assertJsonPath('data.0.cost_raw', 640);

    $this->actingAs($user)
        ->getJson('/api/cabinet/products?period=month&marketplace=ozon&cost=missing')
        ->assertOk()
        ->assertJsonPath('meta.total', 0);
});

test('the cost template is an XLSX with a protected sheet and only the new cost column unlocked', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-28 12:00:00', 'UTC'));

    [$user, $store] = productCostStore();

    $response = $this->actingAs($user)
        ->get('/products/costs/template')
        ->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
        ->assertDownload('sebestoimost-'.$store->id.'-2026-12-28.xlsx');

    $content = $response->getContent();
    expect(str_starts_with($content, 'PK'))->toBeTrue();

    $path = tempnam(sys_get_temp_dir(), 'cost-template');
    file_put_contents($path, $content);

    $rows = XlsxReader::rows($path);

    expect($rows[0])->toHaveCount(7)
        ->and($rows[0][1])->toBe('SKU')
        ->and($rows[0][6])->toBe('New cost')
        ->and($rows[1][0])->toBe((string) $store->id)
        ->and($rows[1][1])->toBe('MUG-350')
        ->and($rows[1][6])->toBe('');

    $zip = new ZipArchive;
    expect($zip->open($path))->toBeTrue();
    $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
    $styles = $zip->getFromName('xl/styles.xml');
    $zip->close();
    @unlink($path);

    expect($sheet)->toContain('sheetProtection')
        ->and($sheet)->toContain('hidden="1"')
        ->and($styles)->toContain('<protection locked="0"/>');
});

test('a cost XLSX can be previewed and confirmed', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-28 12:00:00', 'UTC'));
    Storage::fake('local');

    [$user, $store] = productCostStore();
    $headers = [
        __('mypolka.costs.template.store_id'),
        __('mypolka.costs.template.sku'),
        __('mypolka.costs.template.name'),
        __('mypolka.costs.template.store'),
        __('mypolka.costs.template.marketplace'),
        __('mypolka.costs.template.current_cost'),
        __('mypolka.costs.template.new_cost'),
    ];

    $binary = XlsxWriter::costTemplate($headers, [
        [$store->id, 'MUG-350', 'Nordic Mug', 'Cost Store', 'Ozon', '', '321,50'],
    ], 'Cost', 6, [0]);

    $path = tempnam(sys_get_temp_dir(), 'cost-import');
    file_put_contents($path, $binary);
    $file = new UploadedFile(
        $path,
        'costs.xlsx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        null,
        true,
    );

    $import = $this->actingAs($user)
        ->post('/products/costs/import', ['file' => $file])
        ->assertRedirect(route('products.index'));

    $token = null;
    $import->assertSessionHas('cost_import', function (array $preview) use (&$token): bool {
        $token = $preview['token'];

        return $preview['valid_count'] === 1
            && $preview['issue_count'] === 0
            && $preview['sample'][0]['sku'] === 'MUG-350';
    });

    expect($token)->toBeString()->not->toBeEmpty();

    $this->actingAs($user)
        ->post('/products/costs/import/confirm', ['token' => $token])
        ->assertRedirect(route('products.index'))
        ->assertSessionHas('status');

    $this->assertDatabaseHas('product_costs', [
        'seller_id' => $store->id,
        'sku' => 'MUG-350',
        'cost' => 321.50,
    ]);

    $this->actingAs($user)
        ->getJson('/api/cabinet/products?period=month&marketplace=ozon')
        ->assertOk()
        ->assertJsonPath('data.0.cost_raw', 321.5);

    @unlink($path);
});

test('a cost import reports unmatched rows and does not apply them', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-28 12:00:00', 'UTC'));
    Storage::fake('local');

    [$user, $store] = productCostStore();
    $headers = [
        __('mypolka.costs.template.store_id'),
        __('mypolka.costs.template.sku'),
        __('mypolka.costs.template.name'),
        __('mypolka.costs.template.store'),
        __('mypolka.costs.template.marketplace'),
        __('mypolka.costs.template.current_cost'),
        __('mypolka.costs.template.new_cost'),
    ];

    $binary = XlsxWriter::costTemplate($headers, [
        [$store->id, 'UNKNOWN-SKU', 'Unknown', 'Cost Store', 'Ozon', '', '100'],
    ], 'Cost', 6, [0]);

    $path = tempnam(sys_get_temp_dir(), 'cost-import');
    file_put_contents($path, $binary);
    $file = new UploadedFile(
        $path,
        'costs.xlsx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        null,
        true,
    );

    $import = $this->actingAs($user)
        ->post('/products/costs/import', ['file' => $file])
        ->assertRedirect(route('products.index'));

    $import->assertSessionHas('cost_import', function (array $preview): bool {
        return $preview['token'] === null
            && $preview['valid_count'] === 0
            && $preview['issue_count'] === 1;
    });

    $this->assertDatabaseMissing('product_costs', ['seller_id' => $store->id]);
    @unlink($path);
});

test('cost import rejects files that are not XLSX', function () {
    [$user] = productCostStore();

    $this->actingAs($user)
        ->post('/products/costs/import', [
            'file' => UploadedFile::fake()->createWithContent('costs.txt', 'not an xlsx'),
        ])
        ->assertRedirect(route('products.index'))
        ->assertSessionHas('error');
});
