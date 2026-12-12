<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockReservation extends Model
{
    protected $fillable = [
        'reservation_no', 'branch_id', 'warehouse_id', 'source_type', 'source_id',
        'source_line_id', 'stock_balance_id', 'stock_dimension_id', 'product_id', 'variant_id', 'variant_key',
        'qty_reserved', 'qty_fulfilled', 'qty_released', 'status', 'created_by',
        'released_by', 'released_at', 'last_fulfilled_at',
    ];

    protected function casts(): array
    {
        return [
            'branch_id' => 'integer',
            'warehouse_id' => 'integer',
            'source_id' => 'integer',
            'source_line_id' => 'integer',
            'stock_balance_id' => 'integer',
            'stock_dimension_id' => 'integer',
            'product_id' => 'integer',
            'variant_id' => 'integer',
            'variant_key' => 'integer',
            'qty_reserved' => 'decimal:6',
            'qty_fulfilled' => 'decimal:6',
            'qty_released' => 'decimal:6',
            'released_at' => 'datetime',
            'last_fulfilled_at' => 'datetime',
        ];
    }

    public function warehouse(): BelongsTo { return $this->belongsTo(Warehouse::class); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function variant(): BelongsTo { return $this->belongsTo(ProductVariant::class, 'variant_id'); }
    public function dimension(): BelongsTo { return $this->belongsTo(StockDimension::class, 'stock_dimension_id'); }
    public function balance(): BelongsTo { return $this->belongsTo(StockBalance::class, 'stock_balance_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
}
