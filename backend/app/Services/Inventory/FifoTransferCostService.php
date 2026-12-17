<?php

namespace App\Services\Inventory;

use App\Models\InventoryCostLayer;
use App\Models\InventoryCostLayerMovement;
use App\Models\InventoryTransferCostAllocation;
use App\Models\StockLedger;
use App\Support\DecimalAmount;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FifoTransferCostService
{
    public function planDispatch(int $dimensionId, string $quantity): ?array
    {
        $layers = InventoryCostLayer::query()->where('stock_dimension_id', $dimensionId)
            ->where('status', 'open')->where('remaining_quantity', '>', 0)
            ->orderBy('layer_date')->orderBy('id')->lockForUpdate()->get();
        if ($layers->isEmpty()) return null;
        $remaining = $quantity;
        $allocations = [];
        $total = '0.0000';
        foreach ($layers as $layer) {
            if (DecimalAmount::compareQuantities($remaining, '0') === 0) break;
            $take = DecimalAmount::compareQuantities((string) $layer->remaining_quantity, $remaining) <= 0
                ? (string) $layer->remaining_quantity : $remaining;
            $cost = bcmul($take, (string) $layer->unit_cost_base, 4);
            $allocations[] = ['layer' => $layer, 'quantity' => $take, 'total_cost' => $cost];
            $total = DecimalAmount::add($total, $cost);
            $remaining = DecimalAmount::subtractQuantities($remaining, $take);
        }
        if (DecimalAmount::compareQuantities($remaining, '0') > 0) {
            throw ValidationException::withMessages(['inventory_valuation' => 'Layer FIFO tervaluasi tidak cukup untuk transfer; dispatch dibatalkan.']);
        }
        return ['allocations' => $allocations, 'total_cost' => $total, 'unit_cost' => bcdiv($total, $quantity, 6)];
    }

    public function recordDispatch(array $plan, StockLedger $ledger, int $transferId, int $lineId, int $actorId): void
    {
        foreach ($plan['allocations'] as $item) {
            /** @var InventoryCostLayer $layer */
            $layer = $item['layer'];
            $layer->remaining_quantity = DecimalAmount::subtractQuantities((string) $layer->remaining_quantity, $item['quantity']);
            $layer->status = DecimalAmount::compareQuantities((string) $layer->remaining_quantity, '0') === 0 ? 'depleted' : 'open';
            $layer->save();
            InventoryCostLayerMovement::query()->create([
                'event_id' => (string) Str::uuid(), 'cost_layer_id' => $layer->id, 'stock_ledger_id' => $ledger->id,
                'movement_type' => 'transfer_out', 'quantity_in' => '0.000000', 'quantity_out' => $item['quantity'],
                'unit_cost_base' => $layer->unit_cost_base, 'total_cost_base' => $item['total_cost'],
                'source_type' => 'stock_transfer', 'source_id' => $transferId, 'source_line_id' => $lineId,
                'created_by' => $actorId, 'occurred_at' => $ledger->occurred_at,
            ]);
            InventoryTransferCostAllocation::query()->create([
                'stock_transfer_id' => $transferId, 'transfer_line_id' => $lineId, 'source_cost_layer_id' => $layer->id,
                'source_stock_ledger_id' => $ledger->id, 'quantity' => $item['quantity'],
                'unit_cost_base' => $layer->unit_cost_base, 'total_cost_base' => $item['total_cost'],
                'status' => 'in_transit', 'created_by' => $actorId, 'dispatched_at' => $ledger->occurred_at,
            ]);
        }
    }

    public function receiptPlan(int $transferId, int $lineId, string $quantity): ?array
    {
        $allocations = InventoryTransferCostAllocation::query()->where('stock_transfer_id', $transferId)
            ->where('transfer_line_id', $lineId)->where('status', 'in_transit')
            ->with('sourceLayer')->orderBy('id')->lockForUpdate()->get();
        if ($allocations->isEmpty()) return null;
        $allocated = '0.000000';
        $total = '0.0000';
        foreach ($allocations as $allocation) {
            $allocated = DecimalAmount::addQuantities($allocated, (string) $allocation->quantity);
            $total = DecimalAmount::add($total, (string) $allocation->total_cost_base);
        }
        if (DecimalAmount::compareQuantities($allocated, $quantity) !== 0) {
            throw new \LogicException('Transfer FIFO allocation quantity does not reconcile to the transfer line.');
        }
        return ['allocations' => $allocations, 'total_cost' => $total, 'unit_cost' => bcdiv($total, $quantity, 6)];
    }

    public function recordReceipt(array $plan, StockLedger $ledger, int $destinationDimensionId, int $branchId, int $warehouseId, int $transferId, int $lineId, int $actorId): void
    {
        foreach ($plan['allocations'] as $allocation) {
            $source = $allocation->sourceLayer;
            if (!$source) throw new \LogicException('Original FIFO layer is missing for an in-transit transfer allocation.');
            $child = InventoryCostLayer::query()->create([
                'receipt_cost_resolution_id' => $source->receipt_cost_resolution_id,
                'source_cost_layer_id' => $source->id, 'goods_receipt_item_id' => $source->goods_receipt_item_id,
                'stock_dimension_id' => $destinationDimensionId, 'product_id' => $source->product_id,
                'branch_id' => $branchId, 'warehouse_id' => $warehouseId, 'layer_date' => $source->layer_date,
                'received_quantity' => $allocation->quantity, 'remaining_quantity' => $allocation->quantity,
                'unit_cost_base' => $source->unit_cost_base, 'original_total_cost_base' => $allocation->total_cost_base,
                'status' => 'open',
            ]);
            InventoryCostLayerMovement::query()->create([
                'event_id' => (string) Str::uuid(), 'cost_layer_id' => $child->id, 'stock_ledger_id' => $ledger->id,
                'movement_type' => 'transfer_in', 'quantity_in' => $allocation->quantity, 'quantity_out' => '0.000000',
                'unit_cost_base' => $allocation->unit_cost_base, 'total_cost_base' => $allocation->total_cost_base,
                'source_type' => 'stock_transfer', 'source_id' => $transferId, 'source_line_id' => $lineId,
                'created_by' => $actorId, 'occurred_at' => $ledger->occurred_at,
            ]);
            $allocation->destination_stock_ledger_id = $ledger->id;
            $allocation->destination_cost_layer_id = $child->id;
            $allocation->status = 'received';
            $allocation->received_at = $ledger->occurred_at;
            $allocation->save();
        }
    }
}
