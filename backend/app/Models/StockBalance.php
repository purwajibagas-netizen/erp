<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockBalance extends Model
{
    protected $fillable = ['warehouse_id', 'product_id', 'variant_id', 'variant_key', 'on_hand', 'qty_in_transit', 'reserved_quantity'];

    protected $appends = ['available_quantity'];

    protected function casts(): array
    {
        return [
            'warehouse_id' => 'integer',
            'product_id' => 'integer',
            'variant_id' => 'integer',
            'variant_key' => 'integer',
            'on_hand' => 'decimal:6',
            'qty_in_transit' => 'decimal:6',
            'reserved_quantity' => 'decimal:6',
        ];
    }

    public function getAvailableQuantityAttribute(): string
    {
        return \App\Support\DecimalAmount::subtractQuantities(
            (string) $this->on_hand,
            (string) ($this->reserved_quantity ?? '0.000000')
        );
    }

    public function warehouse(): BelongsTo { return $this->belongsTo(Warehouse::class); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function variant(): BelongsTo { return $this->belongsTo(ProductVariant::class, 'variant_id'); }
}
