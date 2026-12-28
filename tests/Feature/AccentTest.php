<?php

use App\Models\User;

test('the accent picker and persisted palette are available on landing, auth and cabinet pages', function () {
    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Store']);

    foreach (['/', '/login', '/register', '/forgot-password'] as $uri) {
        $this->get($uri)
            ->assertOk()
            ->assertSee('data-accent-picker', false)
            ->assertSee('data-accent-option="green"', false)
            ->assertSee('mypolka-accent', false)
            ->assertSee('root.dataset.accent', false);
    }

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('data-accent-picker', false)
        ->assertSee('data-accent-option="green"', false)
        ->assertSee('mypolka-accent', false)
        ->assertSee('root.dataset.accent', false);
});

test('each accent overrides the Tailwind brand scale', function () {
    $css = file_get_contents(resource_path('css/accent.css'));

    foreach (['green', 'blue', 'purple', 'red'] as $accent) {
        expect($css)->toContain('html[data-accent="'.$accent.'"]');
    }

    expect($css)
        ->toContain('--color-brand-500: #047857;')
        ->toContain('--color-brand-500: #0369a1;')
        ->toContain('--color-brand-500: #6d28d9;')
        ->toContain('--color-brand-500: #b91c1c;')
        ->toContain('--accent: var(--color-brand-500);');
});
