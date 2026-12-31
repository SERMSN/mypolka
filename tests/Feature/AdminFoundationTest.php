<?php

use App\Models\Admin;
use App\Models\AdminAuditLog;
use App\Models\AdminRole;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

function adminRoleForTest(string $code = 'super_admin', array $permissions = ['*']): AdminRole
{
    return AdminRole::query()->firstOrCreate(
        ['code' => $code],
        [
            'name' => ['ru' => $code, 'en' => $code],
            'permissions' => $permissions,
        ],
    );
}

function adminAccountForTest(array $overrides = [], ?AdminRole $role = null): Admin
{
    $role ??= adminRoleForTest();

    return Admin::query()->create(array_merge([
        'role_id' => $role->id,
        'name' => 'Admin User',
        'email' => 'admin@example.com',
        'password' => 'password123',
        'is_active' => true,
    ], $overrides));
}

test('guests and seller accounts cannot access the admin panel', function () {
    $this->get('/admin')->assertRedirect(route('admin.login'));

    $seller = User::factory()->create();

    $this->actingAs($seller)
        ->get('/admin')
        ->assertRedirect(route('admin.login'));
});

test('the admin login page uses the Russian interface by default', function () {
    $this->get(route('admin.login'))
        ->assertOk()
        ->assertSee('Вход в админку')
        ->assertSee(__('mypolka.admin.login.email'));
});

test('an active administrator can sign in and is audited', function () {
    $admin = adminAccountForTest();

    $this->post(route('admin.login.store'), [
        'email' => 'ADMIN@example.com',
        'password' => 'password123',
    ])->assertRedirect(route('admin.dashboard'));

    $this->assertAuthenticatedAs($admin, 'admin');
    expect($admin->fresh()->last_login_at)->not->toBeNull()
        ->and(AdminAuditLog::query()->where('action', 'admin.login')->count())->toBe(1);

    $this->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee(__('mypolka.admin.dashboard.title'))
        ->assertSee(__('mypolka.admin.dashboard.cards.users'))
        ->assertSee(__('mypolka.admin.audit.actions.admin.login'));
});

test('an inactive administrator cannot sign in', function () {
    adminAccountForTest(['is_active' => false]);

    $this->post(route('admin.login.store'), [
        'email' => 'admin@example.com',
        'password' => 'password123',
    ])->assertSessionHasErrors('email');

    $this->assertGuest('admin');
});

test('a role without the dashboard permission is forbidden', function () {
    $role = adminRoleForTest('support', []);
    $admin = adminAccountForTest(['email' => 'support@example.com'], $role);

    $this->actingAs($admin, 'admin')
        ->get(route('admin.dashboard'))
        ->assertForbidden();
});

test('an administrator can sign out and the action is audited', function () {
    $admin = adminAccountForTest();

    $this->actingAs($admin, 'admin')
        ->post(route('admin.logout'))
        ->assertRedirect(route('admin.login'));

    $this->assertGuest('admin');
    expect(AdminAuditLog::query()->where('action', 'admin.logout')->count())->toBe(1);
});

test('the admin create command creates a super administrator', function () {
    $this->artisan('admin:create', [
        'email' => 'new-admin@example.com',
        '--name' => 'New Admin',
        '--password' => 'password123',
    ])->assertSuccessful();

    $admin = Admin::query()->where('email', 'new-admin@example.com')->first();

    expect($admin)->not->toBeNull()
        ->and($admin->role->code)->toBe('super_admin')
        ->and($admin->name)->toBe('New Admin')
        ->and(Hash::check('password123', $admin->password))->toBeTrue();
});
