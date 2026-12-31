<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'inn',
        'avatar_path',
        'store_limit',
        'blocked_at',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    public function seller(): HasOne
    {
        return $this->hasOne(Seller::class);
    }

    public function stores(): HasMany
    {
        return $this->hasMany(Seller::class);
    }

    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class);
    }

    /**
     * Return the seller profile, creating a placeholder one when missing.
     */
    public function ensureSeller(): Seller
    {
        $context = app(\App\Services\Stores\StoreContext::class);

        if ($context->isAll($this)) {
            $seller = $context->aggregate($this);
            $this->setRelation('seller', $seller);

            return $seller;
        }

        $store = $this->activeStore();

        if ($store !== null) {
            $this->setRelation('seller', $store);

            return $store;
        }

        $seller = $this->stores()->create([
            'store_name' => $this->name."'s store",
            'marketplace' => array_key_first(config('marketplaces', [])),
        ]);

        $this->setRelation('seller', $seller);

        return $seller;
    }

    /**
     * The store selected in the current cabinet session, or the first store.
     */
    public function activeStore(): ?Seller
    {
        return app(\App\Services\Stores\StoreContext::class)->current($this);
    }

    /**
     * Public URL of the account avatar, if any.
     */
    public function getAvatarUrlAttribute(): ?string
    {
        return $this->avatar_path
            ? Storage::disk('public')->url($this->avatar_path)
            : null;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'store_limit' => 'integer',
            'blocked_at' => 'datetime',
        ];
    }

    public function isBlocked(): bool
    {
        return $this->blocked_at !== null;
    }
}
