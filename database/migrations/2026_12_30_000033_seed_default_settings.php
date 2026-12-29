<?php

use App\Services\Settings\SettingsService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(SettingsService::class)->seedDefaults();
    }

    public function down(): void
    {
        // Seeded defaults are owned by the settings table and removed with it.
    }
};
