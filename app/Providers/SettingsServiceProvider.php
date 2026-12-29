<?php

namespace App\Providers;

use App\Services\Settings\SettingsService;
use Illuminate\Support\ServiceProvider;
use Throwable;

class SettingsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        try {
            app(SettingsService::class)->applyToConfig();
        } catch (Throwable) {
            // The settings table may not exist yet during install or migrations.
        }
    }
}
