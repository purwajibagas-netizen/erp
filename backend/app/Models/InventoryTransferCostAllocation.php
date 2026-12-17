<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryTransferCostAllocation extends Model
{
    protected static function booted(): void
    {
        static::updating(function (self $allocation): void {
            $allowed = ['destination_stock_ledger_id', 'destination_cost_layer_id', 'status', 'received_at', 'updated_at'];
            foreach (array_keys($allocation->getDirty()) as $field) {
                if (!in_array($field, $allowed, true)) {
                    throw new \LogicException('Transfer cost allocation provenance is immutable.');
                }
            }
            if ($allocation->getOriginal('status') !== 'in_transit' || $allocation->status !== 'received') {
                throw new \LogicException('Only an in-transit allocation can be settled once.');
            }
        });
        static::deleting(fn () => throw new \LogicException('Transfer cost allocations are immutable.'));
    }

    protected $fillable = ['stock_transfer_id', 'transfer_line_id', 'source_cost_layer_id', 'source_stock_ledger_id', 'destination_stock_ledger_id', 'destination_cost_layer_id', 'quantity', 'unit_cost_base', 'total_cost_base', 'status', 'created_by', 'dispatched_at', 'received_at'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:6', 'unit_cost_base' => 'decimal:8', 'total_cost_base' => 'decimal:4', 'dispatched_at' => 'datetime', 'received_at' => 'datetime'];
    }

    public function sourceLayer(): BelongsTo { return $this->belongsTo(InventoryCostLayer::class, 'source_cost_layer_id'); }
    public function destinationLayer(): BelongsTo { return $this->belongsTo(InventoryCostLayer::class, 'destination_cost_layer_id'); }
}
