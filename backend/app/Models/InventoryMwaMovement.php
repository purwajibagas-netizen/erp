<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryMwaMovement extends Model
{
    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('MWA valuation movements are immutable.'));
        static::deleting(fn () => throw new \LogicException('MWA valuation movements cannot be deleted.'));
    }

    protected $fillable = ['event_id', 'mwa_balance_id', 'stock_ledger_id', 'receipt_cost_resolution_id', 'movement_type', 'quantity_in', 'quantity_out', 'unit_cost_base', 'total_cost_base', 'balance_quantity_after', 'balance_value_after', 'average_cost_after', 'source_type', 'source_id', 'source_line_id', 'created_by', 'occurred_at'];

    protected function casts(): array
    {
        return ['mwa_balance_id' => 'integer', 'stock_ledger_id' => 'integer', 'receipt_cost_resolution_id' => 'integer', 'created_by' => 'integer', 'quantity_in' => 'decimal:6', 'quantity_out' => 'decimal:6', 'unit_cost_base' => 'decimal:8', 'total_cost_base' => 'decimal:4', 'balance_quantity_after' => 'decimal:6', 'balance_value_after' => 'decimal:4', 'average_cost_after' => 'decimal:8', 'occurred_at' => 'datetime'];
    }
}
