<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sellers', function (Blueprint $table) {
            $table->string('performance_connection_status', 24)->default('unchecked')->after('performance_client_secret');
            $table->text('performance_connection_error')->nullable()->after('performance_connection_status');
            $table->timestamp('performance_checked_at')->nullable()->after('performance_connection_error');
        });
    }

    public function down(): void
    {
        Schema::table('sellers', function (Blueprint $table) {
            $table->dropColumn([
                'performance_connection_status',
                'performance_connection_error',
                'performance_checked_at',
            ]);
        });
    }
};
