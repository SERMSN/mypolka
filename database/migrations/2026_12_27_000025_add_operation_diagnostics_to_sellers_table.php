<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sellers', function (Blueprint $table) {
            $table->json('api_methods')->nullable()->after('api_key_expires_at');
            $table->timestamp('roles_checked_at')->nullable()->after('api_methods');
            $table->string('reviews_unavailable_reason', 32)->nullable()->after('reviews_unavailable');
        });
    }

    public function down(): void
    {
        Schema::table('sellers', function (Blueprint $table) {
            $table->dropColumn([
                'api_methods',
                'roles_checked_at',
                'reviews_unavailable_reason',
            ]);
        });
    }
};
