<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sellers', function (Blueprint $table) {
            $table->string('data_source', 16)->default('demo')->after('marketplace');
            $table->string('connection_status', 24)->default('unchecked')->after('data_source');
            $table->text('connection_error')->nullable()->after('connection_status');
            $table->timestamp('connection_checked_at')->nullable()->after('connection_error');
            $table->string('ozon_company_name')->nullable()->after('connection_checked_at');
            $table->string('currency_code', 8)->nullable()->after('ozon_company_name');
            $table->string('subscription_type', 32)->nullable()->after('currency_code');
            $table->timestamp('api_key_expires_at')->nullable()->after('subscription_type');
            $table->timestamp('last_synced_at')->nullable()->after('api_key_expires_at');
            $table->string('performance_client_id')->nullable()->after('client_id');
            $table->text('performance_client_secret')->nullable()->after('performance_client_id');
        });
    }

    public function down(): void
    {
        Schema::table('sellers', function (Blueprint $table) {
            $table->dropColumn([
                'data_source',
                'connection_status',
                'connection_error',
                'connection_checked_at',
                'ozon_company_name',
                'currency_code',
                'subscription_type',
                'api_key_expires_at',
                'last_synced_at',
                'performance_client_id',
                'performance_client_secret',
            ]);
        });
    }
};
