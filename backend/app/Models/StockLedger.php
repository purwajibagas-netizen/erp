<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockLedger extends Model
{
    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Stock ledger is immutable; create a reversal or adjustment movement instead.'));
        static::deleting(fn () => throw new \LogicException('Stock ledger is immutable and cannot be deleted.'));
    }

    protected $table = 'stock_ledger';

    protected $fillable = [
        'event_id', 'transaction_uuid', 'branch_id', 'stock_dimension_id', 'warehouse_id', 'product_id', 'variant_id', 'movement_type',
        'quantity_delta', 'qty_in', 'qty_out', 'unit_cost', 'total_cost', 'source_type', 'source_id', 'source_line_id', 'source_reference', 'reason', 'created_by', 'occurred_at', 'transaction_date', 'posted_at',
    ];

    protected function casts(): array
    {
        return ['branch_id' => 'integer', 'stock_dimension_id' => 'integer', 'warehouse_id' => 'integer', 'product_id' => 'integer', 'variant_id' => 'integer', 'quantity_delta' => 'decimal:6', 'qty_in' => 'decimal:6', 'qty_out' => 'decimal:6', 'unit_cost' => 'decimal:6', 'total_cost' => 'decimal:4', 'occurred_at' => 'datetime', 'transaction_date' => 'datetime', 'posted_at' => 'datetime'];
    }

    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function dimension(): BelongsTo { return $this->belongsTo(StockDimension::class, 'stock_dimension_id'); }
    public function warehouse(): BelongsTo { return $this->belongsTo(Warehouse::class); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function variant(): BelongsTo { return $this->belongsTo(ProductVariant::class, 'variant_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
}
