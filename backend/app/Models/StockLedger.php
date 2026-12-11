<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockLedger extends Model
{
    protected $table = 'stock_ledger';

    protected $fillable = [
        'event_id', 'warehouse_id', 'product_id', 'variant_id', 'movement_type',
        'quantity_delta', 'source_type', 'source_reference', 'reason', 'created_by', 'occurred_at',
    ];

    protected function casts(): array
    {
        return ['warehouse_id' => 'integer', 'product_id' => 'integer', 'variant_id' => 'integer', 'quantity_delta' => 'decimal:6', 'occurred_at' => 'datetime'];
    }

    public function warehouse(): BelongsTo { return $this->belongsTo(Warehouse::class); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function variant(): BelongsTo { return $this->belongsTo(ProductVariant::class, 'variant_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
}
