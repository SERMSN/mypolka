<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;

class Admin extends Authenticatable
{
    protected $fillable = [
        'role_id',
        'name',
        'email',
        'password',
        'is_active',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(AdminRole::class, 'role_id');
    }

    public function hasPermission(string $permission): bool
    {
        return $this->role?->allows($permission) ?? false;
    }

    public function isSuperAdmin(): bool
    {
        return $this->role?->code === 'super_admin';
    }

    public function isActiveSuperAdmin(): bool
    {
        return $this->is_active && $this->isSuperAdmin();
    }
}
