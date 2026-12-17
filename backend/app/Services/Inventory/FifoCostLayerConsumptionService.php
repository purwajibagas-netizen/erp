<?php

namespace App\Services\Inventory;

use App\Models\InventoryCostLayer;
use App\Models\InventoryCostConsumption;
use App\Models\InventoryCostLayerMovement;
use App\Models\StockLedger;
use App\Support\DecimalAmount;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FifoCostLayerConsumptionService
{
    /**
     * Lock and calculate FIFO allocations for one stock-ledger issue.
     * A null plan means this stock dimension has no resolved valuation layers yet.
     */
    public function planForOutbound(int $stockDimensionId, string $quantity): ?array
    {
        $layers = InventoryCostLayer::query()
            ->where('stock_dimension_id', $stockDimensionId)
            ->where('status', 'open')
            ->where('remaining_quantity', '>', 0)
            ->orderBy('layer_date')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($layers->isEmpty()) {
            return null;
        }

        $remaining = $quantity;
        $allocations = [];
        $totalCost = '0.0000';

        foreach ($layers as $layer) {
            if (DecimalAmount::compareQuantities($remaining, '0') === 0) {
                break;
            }

            $take = DecimalAmount::compareQuantities((string) $layer->remaining_quantity, $remaining) <= 0
                ? (string) $layer->remaining_quantity
                : $remaining;
            $lineCost = bcmul($take, (string) $layer->unit_cost_base, 4);
            $totalCost = DecimalAmount::add($totalCost, $lineCost);
            $allocations[] = [
                'layer' => $layer,
                'quantity' => $take,
                'total_cost' => $lineCost,
                'unit_cost' => (string) $layer->unit_cost_base,
            ];
            $remaining = DecimalAmount::subtractQuantities($remaining, $take);
        }

        if (DecimalAmount::compareQuantities($remaining, '0') > 0) {
            throw ValidationException::withMessages([
                'inventory_valuation' => 'Kuantitas layer biaya FIFO yang sudah tervaluasi tidak mencukupi untuk Delivery Order. Selesaikan valuasi penerimaan sebelum posting.',
            ]);
        }

        return [
            'allocations' => $allocations,
            'total_cost' => $totalCost,
            'unit_cost' => bcdiv($totalCost, $quantity, 6),
        ];
    }

    public function planForDelivery(int $stockDimensionId, string $quantity): ?array
    {
        return $this->planForOutbound($stockDimensionId, $quantity);
    }

    /** Persist immutable consumption evidence and decrement the locked layer balances. */
    public function recordDeliveryConsumption(array $plan, StockLedger $ledger, int $actorId, int $deliveryOrderId, int $sourceLineId): void
    {
        $this->recordOutboundConsumption($plan, $ledger, $actorId, 'delivery_order', $deliveryOrderId, $sourceLineId, 'delivery_out');
    }

    public function recordOutboundConsumption(array $plan, StockLedger $ledger, int $actorId, string $sourceType, int $sourceId, ?int $sourceLineId, string $movementType): void
    {
        $expected = collect($plan['allocations'])->keyBy(fn (array $allocation): int => (int) $allocation['layer']->id);
        $existingConsumptions = InventoryCostConsumption::query()->where('stock_ledger_id', $ledger->id)->get()->keyBy('cost_layer_id');
        $existingMovements = InventoryCostLayerMovement::query()
            ->where('stock_ledger_id', $ledger->id)
            ->where('movement_type', $movementType)
            ->get()
            ->keyBy('cost_layer_id');

        if ($existingConsumptions->isNotEmpty() || $existingMovements->isNotEmpty()) {
            if ($existingConsumptions->count() !== $expected->count() || $existingMovements->count() !== $expected->count()) {
                throw new \LogicException('Partial FIFO consumption evidence exists for this Stock Ledger event; reconcile before retrying.');
            }

            foreach ($expected as $layerId => $allocation) {
                $consumption = $existingConsumptions->get($layerId);
                $movement = $existingMovements->get($layerId);
                if (!$consumption || !$movement
                    || bccomp((string) $consumption->consumed_quantity, (string) $allocation['quantity'], 6) !== 0
                    || bccomp((string) $consumption->unit_cost_base, (string) $allocation['unit_cost'], 8) !== 0
                    || bccomp((string) $consumption->total_cost_base, (string) $allocation['total_cost'], 4) !== 0
                    || bccomp((string) $movement->quantity_out, (string) $allocation['quantity'], 6) !== 0
                    || bccomp((string) $movement->quantity_in, '0', 6) !== 0
                    || bccomp((string) $movement->unit_cost_base, (string) $allocation['unit_cost'], 8) !== 0
                    || bccomp((string) $movement->total_cost_base, (string) $allocation['total_cost'], 4) !== 0
                    || $movement->source_type !== $sourceType
                    || (int) $movement->source_id !== $sourceId
                    || ($movement->source_line_id === null ? null : (int) $movement->source_line_id) !== $sourceLineId) {
                    throw new \LogicException('FIFO consumption replay does not match the immutable evidence for this Stock Ledger event.');
                }
            }

            return;
        }

        foreach ($plan['allocations'] as $allocation) {
            /** @var InventoryCostLayer $layer */
            $layer = $allocation['layer'];
            $newRemaining = DecimalAmount::subtractQuantities((string) $layer->remaining_quantity, $allocation['quantity']);
            $layer->remaining_quantity = $newRemaining;
            $layer->status = DecimalAmount::compareQuantities($newRemaining, '0') === 0 ? 'depleted' : 'open';
            $layer->save();

            InventoryCostConsumption::query()->create([
                'stock_ledger_id' => $ledger->id,
                'cost_layer_id' => $layer->id,
                'consumed_quantity' => $allocation['quantity'],
                'unit_cost_base' => $allocation['unit_cost'],
                'total_cost_base' => $allocation['total_cost'],
            ]);

            InventoryCostLayerMovement::query()->create([
                'event_id' => (string) Str::uuid(),
                'cost_layer_id' => $layer->id,
                'stock_ledger_id' => $ledger->id,
                'movement_type' => $movementType,
                'quantity_in' => '0.000000',
                'quantity_out' => $allocation['quantity'],
                'unit_cost_base' => $allocation['unit_cost'],
                'total_cost_base' => $allocation['total_cost'],
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'source_line_id' => $sourceLineId,
                'created_by' => $actorId,
                'occurred_at' => $ledger->occurred_at,
            ]);
        }
    }
}
