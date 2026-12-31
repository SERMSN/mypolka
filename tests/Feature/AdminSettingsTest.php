<?php

use App\Models\Admin;
use App\Models\AdminAuditLog;
use App\Models\AdminRole;
use App\Models\Setting;
use App\Services\Settings\SettingsService;
use Illuminate\Support\Facades\Config;

function adminSettingsTestAdmin(): Admin
{
    $role = AdminRole::query()->where('code', 'super_admin')->firstOrFail();

    return Admin::query()->firstOrCreate(
        ['email' => 'admin-settings@example.com'],
        [
            'role_id' => $role->id,
            'name' => 'Admin Settings',
            'password' => 'password123',
            'is_active' => true,
        ],
    );
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<int, string>
 */
function adminSettingsPayload(string $group, array $overrides = []): array
{
    return Setting::query()
        ->where('group_name', $group)
        ->get()
        ->mapWithKeys(function (Setting $setting) use ($overrides): array {
            $value = array_key_exists($setting->key, $overrides)
                ? $overrides[$setting->key]
                : $setting->value;

            if (is_bool($value)) {
                $value = $value ? '1' : '0';
            }

            if (is_array($value)) {
                $value = json_encode($value);
            }

            return [$setting->id => (string) ($value ?? '')];
        })
        ->all();
}

test('the settings pages show groups and located settings', function () {
    $admin = adminSettingsTestAdmin();

    $this->actingAs($admin, 'admin')
        ->get(route('admin.settings.index'))
        ->assertOk()
        ->assertSee('Маркетплейсы')
        ->assertSee('Ozon')
        ->assertSee('Подписка')
        ->assertSee('Открыть раздел');

    $this->actingAs($admin, 'admin')
        ->get(route('admin.settings.index', ['search' => 'trial_days']))
        ->assertOk()
        ->assertSee('Пробный период, дней')
        ->assertSee('subscription.trial_days');

    $this->actingAs($admin, 'admin')
        ->get(route('admin.settings.show', 'subscription'))
        ->assertOk()
        ->assertSee('Подписка')
        ->assertSee('Пробный период, дней')
        ->assertSee('subscription.trial_days');
});

test('an administrator can update subscription settings and the config is applied', function () {
    $admin = adminSettingsTestAdmin();
    $service = app(SettingsService::class);
    $payload = adminSettingsPayload('subscription', [
        'subscription.trial_days' => 21,
        'subscription.expired_visible_products' => 4,
        'subscription.annual_discount_percent' => 15,
        'subscription.existing_account_plan' => 'pro',
        'subscription.existing_account_months' => 2,
    ]);

    $this->actingAs($admin, 'admin')
        ->patch(route('admin.settings.update', 'subscription'), ['settings' => $payload])
        ->assertRedirect(route('admin.settings.show', 'subscription'));

    expect($service->get('subscription.trial_days'))->toBe(21)
        ->and($service->get('subscription.expired_visible_products'))->toBe(4)
        ->and($service->get('subscription.annual_discount_percent'))->toBe(15)
        ->and($service->get('subscription.existing_account_plan'))->toBe('pro')
        ->and(Config::get('subscription.trial_days'))->toBe(21)
        ->and(AdminAuditLog::query()->where('action', 'admin.settings.update')->count())->toBe(1);
});

test('marketplace settings can be disabled and are removed from runtime config', function () {
    $admin = adminSettingsTestAdmin();
    $payload = adminSettingsPayload('marketplaces', [
        'marketplaces.wildberries.enabled' => false,
    ]);

    $this->actingAs($admin, 'admin')
        ->patch(route('admin.settings.update', 'marketplaces'), ['settings' => $payload])
        ->assertRedirect(route('admin.settings.show', 'marketplaces'));

    expect(Setting::query()->where('key', 'marketplaces.wildberries.enabled')->first()->value)->toBeFalse()
        ->and(Config::get('marketplaces.wildberries'))->toBeNull();
});

test('settings validation rejects unsafe values', function () {
    $admin = adminSettingsTestAdmin();
    $ozon = adminSettingsPayload('ozon', ['ozon.timeout' => 0]);

    $this->actingAs($admin, 'admin')
        ->patch(route('admin.settings.update', 'ozon'), ['settings' => $ozon])
        ->assertSessionHasErrors();

    $marketplaces = adminSettingsPayload('marketplaces', ['marketplaces.ozon.color' => 'blue']);

    $this->actingAs($admin, 'admin')
        ->patch(route('admin.settings.update', 'marketplaces'), ['settings' => $marketplaces])
        ->assertSessionHasErrors();
});

test('an administrator can reset a setting to its config default', function () {
    $admin = adminSettingsTestAdmin();
    $service = app(SettingsService::class);
    $setting = Setting::query()->where('key', 'subscription.trial_days')->firstOrFail();
    $service->set('subscription.trial_days', 21);

    $this->actingAs($admin, 'admin')
        ->post(route('admin.settings.reset', $setting))
        ->assertRedirect(route('admin.settings.show', 'subscription'));

    expect($service->get('subscription.trial_days'))->toBe(14)
        ->and(AdminAuditLog::query()->where('action', 'admin.settings.reset')->count())->toBe(1);
});
