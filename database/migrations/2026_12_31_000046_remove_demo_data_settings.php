<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        Setting::query()->where('key', 'like', 'cabinet.demo.%')->delete();
    }

    public function down(): void
    {
        // Demo-store rules were intentionally removed from the admin settings.
    }
};
