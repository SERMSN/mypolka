<?php

use App\Services\Subscriptions\SubscriptionService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(SubscriptionService::class)->backfillExistingAccounts();
    }

    public function down(): void
    {
        // Existing-account grants are not rolled back automatically.
    }
};
