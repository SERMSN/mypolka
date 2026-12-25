<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FinanceAccrualType extends Model
{
    use HasFactory;

    protected $fillable = [
        'marketplace',
        'external_type_id',
        'name',
        'description',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'synced_at' => 'datetime',
        ];
    }
}
