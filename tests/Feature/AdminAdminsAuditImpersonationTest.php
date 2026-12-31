<?php

use App\Models\Admin;
use App\Models\AdminAuditLog;
use App\Models\AdminRole;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

function adminFullTestAdmin(): Admin
{
    $role = AdminRole::query()->where('code', 'super_admin')->firstOrFail();

    return Admin::query()->firstOrCreate(
        ['email' => 'admin-full@example.com'],
        [
            'role_id' => $role->id,
            'name' => 'Admin Full',
            'password' => 'password123',
            'is_active' => true,
        ],
    );
}

test('an administrator can create, edit and delete another administrator', function () {
    $admin = adminFullTestAdmin();
    $role = AdminRole::query()->where('code', 'super_admin')->firstOrFail();

    $this->actingAs($admin, 'admin')
        ->post(route('admin.admins.store'), [
            'name' => 'Second Admin',
            'email' => 'second-admin@example.com',
            'role_id' => $role->id,
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'is_active' => '1',
        ])
        ->assertRedirect(route('admin.admins.index'));

    $second = Admin::query()->where('email', 'second-admin@example.com')->firstOrFail();

    expect($second->name)->toBe('Second Admin')
        ->and(Hash::check('password123', $second->password))->toBeTrue()
        ->and(AdminAuditLog::query()->where('action', 'admin.admins.create')->count())->toBe(1);

    $this->actingAs($admin, 'admin')
        ->patch(route('admin.admins.update', $second), [
            'name' => 'Second Admin Updated',
            'email' => 'second-admin-updated@example.com',
            'role_id' => $role->id,
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
            'is_active' => '0',
        ])
        ->assertRedirect(route('admin.admins.index'));

    $second->refresh();

    expect($second->name)->toBe('Second Admin Updated')
        ->and($second->is_active)->toBeFalse()
        ->and(Hash::check('newpassword123', $second->password))->toBeTrue()
        ->and(AdminAuditLog::query()->where('action', 'admin.admins.update')->count())->toBe(1);

    $this->actingAs($admin, 'admin')
        ->delete(route('admin.admins.destroy', $second))
        ->assertRedirect(route('admin.admins.index'));

    expect(Admin::query()->whereKey($second->id)->exists())->toBeFalse()
        ->and(AdminAuditLog::query()->where('action', 'admin.admins.delete')->count())->toBe(1);
});

test('an administrator cannot deactivate, delete or demote themselves', function () {
    $admin = adminFullTestAdmin();
    $role = AdminRole::query()->where('code', 'super_admin')->firstOrFail();
    $supportRole = AdminRole::query()->create([
        'code' => 'support',
        'name' => ['ru' => 'Поддержка', 'en' => 'Support'],
        'permissions' => ['*'],
    ]);

    $this->actingAs($admin, 'admin')
        ->patch(route('admin.admins.update', $admin), [
            'name' => $admin->name,
            'email' => $admin->email,
            'role_id' => $role->id,
            'password' => '',
            'password_confirmation' => '',
            'is_active' => '0',
        ])
        ->assertSessionHas('error', __('mypolka.admin.admins.cannotDeactivateSelf'));

    $this->actingAs($admin, 'admin')
        ->patch(route('admin.admins.update', $admin), [
            'name' => $admin->name,
            'email' => $admin->email,
            'role_id' => $supportRole->id,
            'password' => '',
            'password_confirmation' => '',
            'is_active' => '1',
        ])
        ->assertSessionHas('error', __('mypolka.admin.admins.cannotDemoteLastSuperAdmin'));

    $this->actingAs($admin, 'admin')
        ->delete(route('admin.admins.destroy', $admin))
        ->assertSessionHas('error', __('mypolka.admin.admins.cannotDeleteSelf'));

    expect($admin->fresh()->is_active)->toBeTrue()
        ->and($admin->fresh()->role->code)->toBe('super_admin');
});

test('the audit list can be filtered and an audit entry shows stored changes', function () {
    $admin = adminFullTestAdmin();
    $user = User::factory()->create(['name' => 'Audit Target', 'email' => 'audit-target@example.com']);
    $log = AdminAuditLog::query()->create([
        'admin_id' => $admin->id,
        'action' => 'admin.users.block',
        'subject_type' => User::class,
        'subject_id' => $user->id,
        'changes' => ['blocked_at' => '2026-12-31T10:00:00+00:00'],
        'reason' => 'Audit filter reason',
        'ip' => '127.0.0.1',
        'user_agent' => 'Test Agent',
    ]);
    AdminAuditLog::query()->create([
        'admin_id' => $admin->id,
        'action' => 'admin.users.unblock',
        'subject_type' => User::class,
        'subject_id' => $user->id,
    ]);

    $this->actingAs($admin, 'admin')
        ->get(route('admin.audit.index', ['action' => 'admin.users.block']))
        ->assertOk()
        ->assertSee(__('mypolka.admin.audit.actions.users.block'))
        ->assertSee('Audit filter reason')
        ->assertSee('Пользователь #'.$user->id);

    $this->actingAs($admin, 'admin')
        ->get(route('admin.audit.show', $log))
        ->assertOk()
        ->assertSee('Audit filter reason')
        ->assertSee('blocked_at')
        ->assertSee('127.0.0.1')
        ->assertSee('Test Agent');
});

test('an administrator can impersonate a seller and return to the admin panel', function () {
    $admin = adminFullTestAdmin();
    $user = User::factory()->create(['name' => 'Impersonated Seller', 'email' => 'impersonated@example.com']);
    $user->stores()->create([
        'store_name' => 'Impersonated Store',
        'marketplace' => 'ozon',
        'data_source' => 'ozon',
    ]);

    $this->actingAs($admin, 'admin')
        ->get(route('admin.users.show', $user))
        ->assertOk()
        ->assertSee(__('mypolka.admin.impersonation.start'));

    $this->actingAs($admin, 'admin')
        ->post(route('admin.users.impersonate', $user))
        ->assertRedirect(route('dashboard'));

    expect(Auth::guard('web')->id())->toBe($user->id)
        ->and(Auth::guard('admin')->id())->toBe($admin->id)
        ->and(session('admin_impersonation.user_id'))->toBe($user->id)
        ->and(AdminAuditLog::query()->where('action', 'admin.users.impersonate')->count())->toBe(1);

    Auth::shouldUse('web');
    $this->get(route('profile.edit'))
        ->assertOk()
        ->assertSee(__('mypolka.admin.impersonation.stop'))
        ->assertSee('Impersonated Seller');

    $this->post(route('admin.impersonation.stop'))
        ->assertRedirect(route('admin.users.show', $user));

    expect(Auth::guard('web')->check())->toBeFalse()
        ->and(Auth::guard('admin')->id())->toBe($admin->id)
        ->and(session()->has('admin_impersonation'))->toBeFalse()
        ->and(AdminAuditLog::query()->where('action', 'admin.users.impersonate_stop')->count())->toBe(1);
});

test('a blocked seller cannot be impersonated', function () {
    $admin = adminFullTestAdmin();
    $user = User::factory()->create(['email' => 'blocked-impersonation@example.com']);
    $user->forceFill(['blocked_at' => now()])->save();

    $this->actingAs($admin, 'admin')
        ->post(route('admin.users.impersonate', $user))
        ->assertSessionHas('error', __('mypolka.admin.impersonation.blockedUser'));

    expect(Auth::guard('web')->check())->toBeFalse()
        ->and(session()->has('admin_impersonation'))->toBeFalse();
});
