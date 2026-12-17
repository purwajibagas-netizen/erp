<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockDimension extends Model
{
    protected $fillable = [
        'branch_id', 'warehouse_id', 'product_id', 'variant_id', 'location_id',
        'batch_id', 'serial_id', 'canonical_key', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'branch_id' => 'integer',
            'warehouse_id' => 'integer',
            'product_id' => 'integer',
            'variant_id' => 'integer',
            'location_id' => 'integer',
            'batch_id' => 'integer',
            'serial_id' => 'integer',
        ];
    }

    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function warehouse(): BelongsTo { return $this->belongsTo(Warehouse::class); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function variant(): BelongsTo { return $this->belongsTo(ProductVariant::class, 'variant_id'); }
    public function location(): BelongsTo { return $this->belongsTo(WarehouseLocation::class, 'location_id'); }
    public function batch(): BelongsTo { return $this->belongsTo(Batch::class); }
    public function serial(): BelongsTo { return $this->belongsTo(SerialNumber::class, 'serial_id'); }
    public function balance(): HasOne { return $this->hasOne(StockBalance::class); }
    public function conditionBalances(): HasMany { return $this->hasMany(StockConditionBalance::class, 'stock_dimension_id'); }
    public function conditionMovements(): HasMany { return $this->hasMany(StockConditionMovement::class, 'stock_dimension_id'); }
    public function opnameItems(): HasMany { return $this->hasMany(StockOpnameItem::class, 'stock_dimension_id'); }
}