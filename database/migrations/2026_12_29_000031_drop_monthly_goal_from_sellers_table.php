<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('sellers', 'monthly_goal')) {
            Schema::table('sellers', function (Blueprint $table) {
                $table->dropColumn('monthly_goal');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('sellers', 'monthly_goal')) {
            Schema::table('sellers', function (Blueprint $table) {
                $table->unsignedBigInteger('monthly_goal')->nullable()->after('subscription_type');
            });
        }
    }
};
