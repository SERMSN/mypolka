<?php

use App\Models\User;

test('myPolka brand assets are shipped in public', function () {
    $assets = [
        'favicon.ico',
        'assets/images/logo/mypolka-logo.svg',
        'assets/images/logo/mypolka-logo-dark.svg',
        'assets/images/logo/mypolka-mark.svg',
        'assets/images/favicon/favicon.svg',
        'assets/images/favicon/favicon-32x32.png',
        'assets/images/favicon/apple-touch-icon.png',
    ];

    foreach ($assets as $asset) {
        expect(public_path($asset))->toBeFile();
    }
});

test('the layouts use the myPolka brand and favicons', function () {
    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Store']);

    $this->get('/')
        ->assertOk()
        ->assertSee('<title>myPolka', false)
        ->assertSee('mypolka-logo.svg', false)
        ->assertSee('mypolka-logo-dark.svg', false)
        ->assertSee('alt="myPolka"', false)
        ->assertSee('favicon.ico', false)
        ->assertSee('favicon.ico?v=', false)
        ->assertSee('assets/images/favicon/favicon.svg', false)
        ->assertSee('assets/images/favicon/apple-touch-icon.png', false);

    $this->get('/login')
        ->assertOk()
        ->assertSee('mypolka-logo-dark.svg', false);

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('mypolka-logo.svg', false)
        ->assertSee('aria-label="myPolka"', false);
});

test('the favicons use an edge-filling bar-chart mark', function () {
    $favicon = file_get_contents(public_path('assets/images/favicon/favicon.svg'));
    $touchIcon = file_get_contents(public_path('assets/images/favicon/apple-touch-icon.svg'));

    expect($favicon)
        ->toContain('<rect width="40" height="40" rx="11"')
        ->toContain('M7.2 32H32.8')
        ->toContain('M12.5 30.2V22')
        ->toContain('M20 30.2V16')
        ->toContain('M27.5 30.2V9');

    expect($touchIcon)
        ->toContain('viewBox="0 0 180 180"')
        ->toContain('M7.2 32H32.8')
        ->toContain('M27.5 30.2V9');
});

test('marketplace colors stay in sync between config, CSS tokens and the landing chart', function () {
    $marketplaces = config('marketplaces');
    $css = file_get_contents(resource_path('css/app.css'));
    $response = $this->get('/');

    expect(array_keys($marketplaces))->toBe(['wildberries', 'ozon', 'yandex_market']);

    foreach ($marketplaces as $key => $marketplace) {
        $token = '--color-'.substr($marketplace['dot_class'], 3);

        expect($marketplace['color'])->toMatch('/^#[0-9A-F]{6}$/')
            ->and($css)->toContain("{$token}: {$marketplace['color']};")
            ->and($marketplace['dot_class'])->toBe('bg-marketplace-'.str_replace('_', '-', $key));

        $response->assertSee(__($marketplace['label']))
            ->assertSee($marketplace['dot_class'], false);
    }

    $response->assertSee('data-dashboard-chart="seller-marketplaces"', false)
        ->assertSee(e(json_encode(array_column($marketplaces, 'color'))), false);
});
