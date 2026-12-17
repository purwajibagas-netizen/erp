<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryCostLayerMovement extends Model
{
    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Cost layer movements are immutable; post a compensating movement.'));
        static::deleting(fn () => throw new \LogicException('Cost layer movements are immutable and cannot be deleted.'));
    }

    protected $fillable = ['event_id', 'cost_layer_id', 'stock_ledger_id', 'movement_type', 'quantity_in', 'quantity_out', 'unit_cost_base', 'total_cost_base', 'source_type', 'source_id', 'source_line_id', 'created_by', 'occurred_at'];

    protected function casts(): array
    {
        return ['quantity_in' => 'decimal:6', 'quantity_out' => 'decimal:6', 'unit_cost_base' => 'decimal:8', 'total_cost_base' => 'decimal:4', 'occurred_at' => 'datetime'];
    }

    public function layer(): BelongsTo { return $this->belongsTo(InventoryCostLayer::class, 'cost_layer_id'); }
    public function stockLedger(): BelongsTo { return $this->belongsTo(StockLedger::class, 'stock_ledger_id'); }
}
