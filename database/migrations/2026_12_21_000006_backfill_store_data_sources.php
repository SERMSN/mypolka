<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $demoEmail = 'demo@mypolka.test';

        DB::table('sellers')
            ->join('users', 'users.id', '=', 'sellers.user_id')
            ->where('users.email', '!=', $demoEmail)
            ->where('sellers.data_source', 'demo')
            ->where('sellers.marketplace', 'ozon')
            ->update(['sellers.data_source' => 'ozon']);

        DB::table('sellers')
            ->join('users', 'users.id', '=', 'sellers.user_id')
            ->where('users.email', '!=', $demoEmail)
            ->where('sellers.data_source', 'demo')
            ->where(function ($query): void {
                $query->whereNull('sellers.marketplace')
                    ->orWhere('sellers.marketplace', '!=', 'ozon');
            })
            ->update(['sellers.data_source' => 'none']);
    }

    public function down(): void
    {
        $demoEmail = 'demo@mypolka.test';

        DB::table('sellers')
            ->join('users', 'users.id', '=', 'sellers.user_id')
            ->where('users.email', '!=', $demoEmail)
            ->update(['sellers.data_source' => 'demo']);
    }
};
