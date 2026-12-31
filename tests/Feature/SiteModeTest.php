<?php

use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\Setting;
use App\Models\User;
use App\Services\Settings\SettingsService;

function siteModeTestAdmin(): Admin
{
    $role = AdminRole::query()->where('code', 'super_admin')->firstOrFail();

    return Admin::query()->firstOrCreate(
        ['email' => 'admin-site-mode@example.com'],
        [
            'role_id' => $role->id,
            'name' => 'Site Mode Admin',
            'password' => 'password123',
            'is_active' => true,
        ],
    );
}

function setSiteMode(bool $enabled, string $mode = 'maintenance'): void
{
    $settings = app(SettingsService::class);
    $settings->set('maintenance.enabled', $enabled);
    $settings->set('maintenance.mode', $mode);
}

test('maintenance mode shows a 503 page to visitors and sellers', function () {
    setSiteMode(true, 'maintenance');

    $this->get('/')
        ->assertStatus(503)
        ->assertSee('<title>Maintenance · myPolka</title>', false)
        ->assertSee('The site is temporarily unavailable');
    $this->get('/login')->assertStatus(503);

    $seller = User::factory()->create();
    $seller->seller()->create(['store_name' => 'Blocked by mode']);

    $this->actingAs($seller)
        ->get('/dashboard')
        ->assertStatus(503)
        ->assertSee('The site is temporarily unavailable');
});

test('coming soon mode shows a 200 page to visitors', function () {
    setSiteMode(true, 'coming_soon');

    $this->get('/')
        ->assertOk()
        ->assertSee('<title>Coming soon · myPolka</title>', false)
        ->assertSee('We are getting ready to launch');

    $this->get('/dashboard')
        ->assertOk()
        ->assertSee('We are getting ready to launch');
});

test('the locale switcher works while the site mode is enabled', function () {
    setSiteMode(true, 'coming_soon');

    $this->get('/')->assertOk()->assertSee('We are getting ready to launch');
    $this->get('/locale/ru')->assertRedirect();
    $this->get('/')->assertOk()->assertSee('Мы готовимся к запуску');
});

test('the locale switcher works on the maintenance page', function () {
    setSiteMode(true, 'maintenance');

    $this->get('/')->assertStatus(503)->assertSee('The site is temporarily unavailable');
    $this->get('/locale/ru')->assertRedirect();
    $this->get('/')->assertStatus(503)->assertSee('Сайт временно недоступен');
});

test('administrators and the health endpoint bypass the site mode', function () {
    setSiteMode(true, 'maintenance');
    $admin = siteModeTestAdmin();

    $this->get('/up')->assertOk();
    $this->get('/admin/login')->assertOk();

    $this->actingAs($admin, 'admin')
        ->get('/admin')
        ->assertOk();

    $this->actingAs($admin, 'admin')
        ->get('/')
        ->assertOk()
        ->assertDontSee('The site is temporarily unavailable');
});

test('the site mode is inactive by default', function () {
    $this->get('/')->assertOk();
    $this->get('/login')->assertOk();
});

test('an administrator can enable and change the site mode from settings', function () {
    $admin = siteModeTestAdmin();
    $settings = Setting::query()
        ->whereIn('key', ['maintenance.enabled', 'maintenance.mode'])
        ->get()
        ->keyBy('key');

    expect($settings)->toHaveCount(2);

    $this->actingAs($admin, 'admin')
        ->get(route('admin.settings.show', 'maintenance'))
        ->assertOk()
        ->assertSee('Режим сайта')
        ->assertSee('maintenance.mode');

    $this->actingAs($admin, 'admin')
        ->patch(route('admin.settings.update', 'maintenance'), [
            'settings' => [
                $settings['maintenance.enabled']->id => '1',
                $settings['maintenance.mode']->id => 'coming_soon',
            ],
        ])
        ->assertRedirect(route('admin.settings.show', 'maintenance'));

    expect(config('maintenance.enabled'))->toBeTrue()
        ->and(config('maintenance.mode'))->toBe('coming_soon');

    $this->actingAs($admin, 'admin')
        ->patch(route('admin.settings.update', 'maintenance'), [
            'settings' => [
                $settings['maintenance.enabled']->id => '1',
                $settings['maintenance.mode']->id => 'unknown',
            ],
        ])
        ->assertSessionHasErrors('settings.'.$settings['maintenance.mode']->id);
});
