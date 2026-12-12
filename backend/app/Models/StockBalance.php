<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockBalance extends Model
{
    protected $fillable = ['stock_dimension_id', 'warehouse_id', 'product_id', 'variant_id', 'variant_key', 'on_hand', 'qty_in_transit', 'reserved_quantity', 'qty_quarantine', 'qty_damaged'];

    protected $appends = ['available_quantity'];

    protected function casts(): array
    {
        return [
            'stock_dimension_id' => 'integer',
            'warehouse_id' => 'integer',
            'product_id' => 'integer',
            'variant_id' => 'integer',
            'variant_key' => 'integer',
            'on_hand' => 'decimal:6',
            'qty_in_transit' => 'decimal:6',
            'reserved_quantity' => 'decimal:6',
            'qty_quarantine' => 'decimal:6',
            'qty_damaged' => 'decimal:6',
        ];
    }

    public function getAvailableQuantityAttribute(): string
    {
        $eligibleOnHand = \App\Support\DecimalAmount::subtractQuantities(
            (string) $this->on_hand,
            (string) ($this->qty_quarantine ?? '0.000000')
        );
        $eligibleOnHand = \App\Support\DecimalAmount::subtractQuantities(
            $eligibleOnHand,
            (string) ($this->qty_damaged ?? '0.000000')
        );

        return \App\Support\DecimalAmount::subtractQuantities(
            $eligibleOnHand,
            (string) ($this->reserved_quantity ?? '0.000000')
        );
    }

    public function dimension(): BelongsTo { return $this->belongsTo(StockDimension::class, 'stock_dimension_id'); }
    public function warehouse(): BelongsTo { return $this->belongsTo(Warehouse::class); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function variant(): BelongsTo { return $this->belongsTo(ProductVariant::class, 'variant_id'); }
}
