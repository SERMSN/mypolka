<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'seller_id',
        'marketplace',
        'external_product_id',
        'offer_id',
        'sku',
        'name',
        'category_id',
        'category_name',
        'type_id',
        'type_name',
        'brand',
        'price',
        'old_price',
        'min_price',
        'net_price',
        'price_indexes',
        'commissions',
        'acquiring',
        'cost',
        'currency',
        'stock_available',
        'stock_fbo',
        'stock_fbs',
        'in_transit',
        'photo_count',
        'video_count',
        'description_length',
        'characteristics_count',
        'content_rating',
        'description',
        'images',
        'barcodes',
        'attributes',
        'raw',
        'has_photo',
        'has_barcode',
        'has_seo_title',
        'has_seo_description',
        'has_video',
        'archived',
        'is_present',
        'status',
        'raw_status',
        'synced_at',
        'price_synced_at',
        'stock_synced_at',
    ];

    protected $hidden = [
        'raw',
    ];

    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }

    public function priceSnapshots(): HasMany
    {
        return $this->hasMany(ProductPriceSnapshot::class);
    }

    public function stockSnapshots(): HasMany
    {
        return $this->hasMany(ProductStockSnapshot::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'old_price' => 'decimal:2',
            'min_price' => 'decimal:2',
            'net_price' => 'decimal:2',
            'price_indexes' => 'array',
            'commissions' => 'array',
            'acquiring' => 'decimal:2',
            'cost' => 'decimal:2',
            'content_rating' => 'decimal:2',
            'stock_available' => 'integer',
            'stock_fbo' => 'integer',
            'stock_fbs' => 'integer',
            'in_transit' => 'integer',
            'photo_count' => 'integer',
            'video_count' => 'integer',
            'description_length' => 'integer',
            'characteristics_count' => 'integer',
            'images' => 'array',
            'barcodes' => 'array',
            'attributes' => 'array',
            'raw' => 'array',
            'has_photo' => 'boolean',
            'has_barcode' => 'boolean',
            'has_seo_title' => 'boolean',
            'has_seo_description' => 'boolean',
            'has_video' => 'boolean',
            'archived' => 'boolean',
            'is_present' => 'boolean',
            'synced_at' => 'datetime',
            'price_synced_at' => 'datetime',
            'stock_synced_at' => 'datetime',
        ];
    }
}
