<?php

use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\User;

function themeInitScriptRunsInHead(string $html): bool
{
    $script = strpos($html, "root.classList.toggle('dark', theme === 'dark')");
    $headEnd = strpos($html, '</head>');

    return $script !== false && $headEnd !== false && $script < $headEnd;
}

test('all layouts apply the saved theme in the document head', function () {
    $landing = $this->get('/')->assertOk();
    expect(themeInitScriptRunsInHead($landing->getContent()))->toBeTrue();

    $login = $this->get('/login')->assertOk();
    expect(themeInitScriptRunsInHead($login->getContent()))->toBeTrue();

    $user = User::factory()->create();
    $profile = $this->actingAs($user)->get('/profile')->assertOk();
    expect(themeInitScriptRunsInHead($profile->getContent()))->toBeTrue();

    $role = AdminRole::query()->where('code', 'super_admin')->firstOrFail();
    $admin = Admin::query()->create([
        'role_id' => $role->id,
        'name' => 'Theme Admin',
        'email' => 'theme-admin@example.com',
        'password' => 'password123',
        'is_active' => true,
    ]);
    $adminPage = $this->actingAs($admin, 'admin')->get(route('admin.dashboard'))->assertOk();
    expect(themeInitScriptRunsInHead($adminPage->getContent()))->toBeTrue();
});
