<?php

namespace App\Console\Commands;

use App\Models\Admin;
use App\Models\AdminRole;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class CreateAdminCommand extends Command
{
    protected $signature = 'admin:create
        {email : Administrator email}
        {--name= : Administrator name}
        {--password= : Administrator password}';

    protected $description = 'Create a super administrator account';

    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Некорректный email.');

            return self::FAILURE;
        }

        if (Admin::query()->where('email', $email)->exists()) {
            $this->error('Администратор с таким email уже существует.');

            return self::FAILURE;
        }

        $password = $this->option('password');
        $generated = false;

        if (! $password) {
            $password = $this->secret('Пароль администратора');
        }

        if (! $password) {
            $password = Str::password(16, symbols: false);
            $generated = true;
        }

        if (strlen((string) $password) < 8) {
            $this->error('Пароль должен содержать минимум 8 символов.');

            return self::FAILURE;
        }

        $role = AdminRole::query()->where('code', 'super_admin')->firstOrFail();
        $name = (string) ($this->option('name') ?: 'Super Admin');

        $admin = Admin::query()->create([
            'role_id' => $role->id,
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'is_active' => true,
        ]);

        $this->info('Администратор создан: '.$admin->email);

        if ($generated) {
            $this->line('Сгенерированный пароль: '.$password);
        }

        return self::SUCCESS;
    }
}
