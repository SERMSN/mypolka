<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('admin_roles')->updateOrInsert(
            ['code' => 'super_admin'],
            [
                'name' => json_encode(['ru' => 'Суперадминистратор', 'en' => 'Super admin'], JSON_UNESCAPED_UNICODE),
                'permissions' => json_encode(['*']),
                'is_system' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );
    }

    public function down(): void
    {
        DB::table('admin_roles')->where('code', 'super_admin')->delete();
    }
};
