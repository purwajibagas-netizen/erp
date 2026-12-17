<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryCostConsumption extends Model
{
    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Cost layer consumptions are immutable; post a compensating valuation movement.'));
        static::deleting(fn () => throw new \LogicException('Cost layer consumptions are immutable and cannot be deleted.'));
    }

    protected $fillable = ['stock_ledger_id', 'cost_layer_id', 'consumed_quantity', 'unit_cost_base', 'total_cost_base'];

    protected function casts(): array
    {
        return ['consumed_quantity' => 'decimal:6', 'unit_cost_base' => 'decimal:8', 'total_cost_base' => 'decimal:4'];
    }

    public function stockLedger(): BelongsTo { return $this->belongsTo(StockLedger::class, 'stock_ledger_id'); }
    public function layer(): BelongsTo { return $this->belongsTo(InventoryCostLayer::class, 'cost_layer_id'); }
}
