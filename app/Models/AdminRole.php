<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class AdminRole extends Model
{
    protected $fillable = [
        'code',
        'name',
        'permissions',
        'is_system',
    ];

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'permissions' => 'array',
            'is_system' => 'boolean',
        ];
    }

    public function localizedName(?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $name = is_array($this->name) ? $this->name : [];

        return (string) ($name[$locale] ?? $name['en'] ?? $name[array_key_first($name)] ?? $this->code);
    }

    public function allows(string $permission): bool
    {
        foreach ($this->permissions ?? [] as $granted) {
            if ($granted === '*' || Str::is($granted, $permission)) {
                return true;
            }
        }

        return false;
    }
}
