<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Product extends Model
{
    protected $fillable = [
        'public_id', 'code', 'name', 'category_id', 'brand_id', 'product_type',
        'base_unit_id', 'tracking_type', 'valuation_method', 'is_stock_item', 'is_purchasable',
        'is_sellable', 'is_manufactured', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_stock_item' => 'boolean',
            'is_purchasable' => 'boolean',
            'is_sellable' => 'boolean',
            'is_manufactured' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function category(): BelongsTo { return $this->belongsTo(ProductCategory::class, 'category_id'); }
    public function brand(): BelongsTo { return $this->belongsTo(Brand::class); }
    public function baseUnit(): BelongsTo { return $this->belongsTo(Unit::class, 'base_unit_id'); }
    public function variants(): HasMany { return $this->hasMany(ProductVariant::class); }
    public function uomConversions(): HasMany { return $this->hasMany(ProductUomConversion::class); }
    public function batchConfig(): HasOne { return $this->hasOne(ProductBatchConfig::class); }
}
