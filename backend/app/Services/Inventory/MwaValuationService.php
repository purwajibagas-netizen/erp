<?php

namespace App\Services\Inventory;

use App\Models\InventoryMwaBalance;
use App\Models\InventoryMwaMovement;
use App\Models\StockLedger;
use App\Support\DecimalAmount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class MwaValuationService
{
    /** Record an incoming valued quantity. Caller must own the encompassing business transaction. */
    public function receive(int $warehouseId, int $productId, string $quantity, string $totalCostBase, int $actorId, string $sourceType, int $sourceId, ?int $sourceLineId, ?int $resolutionId = null, ?StockLedger $ledger = null, string $movementType = 'receipt'): InventoryMwaBalance
    {
        if (DecimalAmount::compareQuantities($quantity, '0') <= 0 || DecimalAmount::compareAmounts($totalCostBase, '0') < 0) {
            throw ValidationException::withMessages(['inventory_valuation' => 'Kuantitas penerimaan harus positif dan nilai biaya tidak boleh negatif.']);
        }

        if ($resolutionId !== null) {
            $prior = InventoryMwaMovement::query()->where('receipt_cost_resolution_id', $resolutionId)->first();
            if ($prior) {
                if (bccomp((string) $prior->quantity_in, $quantity, 6) !== 0
                    || bccomp((string) $prior->total_cost_base, $totalCostBase, 4) !== 0
                    || $prior->source_type !== $sourceType || (int) $prior->source_id !== $sourceId
                    || ($prior->source_line_id === null ? null : (int) $prior->source_line_id) !== $sourceLineId) {
                    throw new \LogicException('MWA receipt replay differs from immutable resolution evidence.');
                }
                return InventoryMwaBalance::query()->findOrFail($prior->mwa_balance_id);
            }
        }

        DB::table('inventory_mwa_balances')->insertOrIgnore([
            'warehouse_id' => $warehouseId, 'product_id' => $productId,
            'quantity_on_hand' => '0.000000', 'inventory_value_base' => '0.0000', 'average_unit_cost_base' => '0.00000000',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $balance = InventoryMwaBalance::query()->where('warehouse_id', $warehouseId)->where('product_id', $productId)->lockForUpdate()->firstOrFail();
        $newQty = DecimalAmount::addQuantities((string) $balance->quantity_on_hand, $quantity);
        $newValue = DecimalAmount::add((string) $balance->inventory_value_base, $totalCostBase);
        $newAverage = bccomp($newQty, '0', 6) === 0 ? '0.00000000' : $this->divideRounded($newValue, $newQty, 8);
        $unitCost = $this->divideRounded($totalCostBase, $quantity, 8);
        $balance->update(['quantity_on_hand' => $newQty, 'inventory_value_base' => $newValue, 'average_unit_cost_base' => $newAverage]);
        InventoryMwaMovement::query()->create([
            'event_id' => (string) Str::uuid(), 'mwa_balance_id' => $balance->id,
            'stock_ledger_id' => $ledger?->id, 'receipt_cost_resolution_id' => $resolutionId, 'movement_type' => $movementType,
            'quantity_in' => $quantity, 'quantity_out' => '0.000000', 'unit_cost_base' => $unitCost,
            'total_cost_base' => $totalCostBase, 'balance_quantity_after' => $newQty,
            'balance_value_after' => $newValue, 'average_cost_after' => $newAverage,
            'source_type' => $sourceType, 'source_id' => $sourceId, 'source_line_id' => $sourceLineId,
            'created_by' => $actorId, 'occurred_at' => now(),
        ]);
        return $balance->fresh();
    }

    public function recordTransferDispatch(array $plan, StockLedger $ledger, int $transferId, int $lineId, int $actorId): void
    {
        $existing = DB::table('inventory_mwa_transfer_allocations')->where('transfer_line_id', $lineId)->first();
        if ($existing) {
            if ((int) $existing->source_stock_ledger_id !== (int) $ledger->id
                || bccomp((string) $existing->quantity, (string) $plan['quantity'], 6) !== 0
                || bccomp((string) $existing->unit_cost_base, (string) $plan['unit_cost'], 8) !== 0
                || bccomp((string) $existing->total_cost_base, (string) $plan['total_cost'], 4) !== 0) {
                throw new \LogicException('MWA transfer dispatch replay differs from immutable allocation.');
            }
            return;
        }
        $this->recordOutbound($plan, $ledger, $actorId, 'stock_transfer', $transferId, $lineId, 'transfer_out');
        DB::table('inventory_mwa_transfer_allocations')->insert([
            'stock_transfer_id' => $transferId, 'transfer_line_id' => $lineId,
            'source_stock_ledger_id' => $ledger->id, 'quantity' => $plan['quantity'],
            'unit_cost_base' => $plan['unit_cost'], 'total_cost_base' => $plan['total_cost'],
            'status' => 'in_transit', 'created_by' => $actorId, 'dispatched_at' => $ledger->occurred_at,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function planTransferReceipt(int $transferId, int $lineId, string $quantity): array
    {
        $allocation = DB::table('inventory_mwa_transfer_allocations')->where('stock_transfer_id', $transferId)
            ->where('transfer_line_id', $lineId)->lockForUpdate()->first();
        if (!$allocation || $allocation->status !== 'in_transit'
            || bccomp((string) $allocation->quantity, $quantity, 6) !== 0) {
            throw ValidationException::withMessages(['inventory_valuation' => 'Alokasi biaya MWA transfer tidak tersedia atau kuantitas receipt tidak cocok.']);
        }
        return ['allocation' => $allocation, 'quantity' => $quantity,
            'unit_cost' => (string) $allocation->unit_cost_base, 'total_cost' => (string) $allocation->total_cost_base];
    }

    public function recordTransferReceipt(array $plan, StockLedger $ledger, int $warehouseId, int $productId, int $actorId, int $transferId, int $lineId): void
    {
        $allocation = DB::table('inventory_mwa_transfer_allocations')->where('transfer_line_id', $lineId)->lockForUpdate()->first();
        if (!$allocation) throw new \LogicException('MWA transfer allocation is missing.');
        if ($allocation->status === 'received') {
            if ((int) $allocation->destination_stock_ledger_id !== (int) $ledger->id) throw new \LogicException('MWA transfer receipt replay references another ledger event.');
            return;
        }
        if ($allocation->status !== 'in_transit' || bccomp((string) $allocation->quantity, (string) $plan['quantity'], 6) !== 0
            || bccomp((string) $allocation->total_cost_base, (string) $plan['total_cost'], 4) !== 0) {
            throw new \LogicException('MWA transfer receipt differs from dispatch valuation.');
        }
        $this->receive($warehouseId, $productId, (string) $plan['quantity'], (string) $plan['total_cost'], $actorId,
            'stock_transfer', $transferId, $lineId);
        DB::table('inventory_mwa_transfer_allocations')->where('id', $allocation->id)->update([
            'destination_stock_ledger_id' => $ledger->id, 'status' => 'received', 'received_at' => $ledger->occurred_at, 'updated_at' => now(),
        ]);
    }

    /** Lock and calculate an outbound at the warehouse/product moving average. */
    public function planOutbound(int $warehouseId, int $productId, string $quantity): array
    {
        $balance = InventoryMwaBalance::query()->where('warehouse_id', $warehouseId)->where('product_id', $productId)->lockForUpdate()->first();
        if (!$balance || DecimalAmount::compareQuantities((string) $balance->quantity_on_hand, $quantity) < 0) {
            throw ValidationException::withMessages(['inventory_valuation' => 'Saldo MWA gudang tidak mencukupi untuk pengeluaran.']);
        }
        $unitCost = (string) $balance->average_unit_cost_base;
        $totalCost = $this->multiplyRounded($quantity, $unitCost, 4);
        return ['balance' => $balance, 'quantity' => $quantity, 'unit_cost' => $unitCost, 'total_cost' => $totalCost];
    }

    /** Apply a previously locked outbound plan and persist immutable movement evidence. */
    public function recordOutbound(array $plan, StockLedger $ledger, int $actorId, string $sourceType, int $sourceId, ?int $sourceLineId, string $movementType): void
    {
        $balance = $plan['balance'];
        $existing = InventoryMwaMovement::query()->where('stock_ledger_id', $ledger->id)->first();
        if ($existing) {
            if ((int) $existing->mwa_balance_id !== (int) $balance->id
                || bccomp((string) $existing->quantity_out, (string) $plan['quantity'], 6) !== 0
                || bccomp((string) $existing->unit_cost_base, (string) $plan['unit_cost'], 8) !== 0
                || bccomp((string) $existing->total_cost_base, (string) $plan['total_cost'], 4) !== 0
                || $existing->source_type !== $sourceType || (int) $existing->source_id !== $sourceId
                || ($existing->source_line_id === null ? null : (int) $existing->source_line_id) !== $sourceLineId
                || $existing->movement_type !== $movementType) {
                throw new \LogicException('MWA outbound replay differs from immutable movement evidence.');
            }
            return;
        }
        $newQty = DecimalAmount::subtractQuantities((string) $balance->quantity_on_hand, $plan['quantity']);
        $newValue = DecimalAmount::subtractAmounts((string) $balance->inventory_value_base, $plan['total_cost']);
        if (DecimalAmount::compareAmounts($newValue, '0') < 0) {
            throw new \LogicException('MWA outbound would create a negative inventory value.');
        }
        $newAverage = DecimalAmount::compareQuantities($newQty, '0') === 0 ? '0.00000000' : $this->divideRounded($newValue, $newQty, 8);
        $balance->update(['quantity_on_hand' => $newQty, 'inventory_value_base' => $newValue, 'average_unit_cost_base' => $newAverage]);
        InventoryMwaMovement::query()->create([
            'event_id' => (string) Str::uuid(), 'mwa_balance_id' => $balance->id, 'stock_ledger_id' => $ledger->id,
            'movement_type' => $movementType, 'quantity_in' => '0.000000', 'quantity_out' => $plan['quantity'],
            'unit_cost_base' => $plan['unit_cost'], 'total_cost_base' => $plan['total_cost'],
            'balance_quantity_after' => $newQty, 'balance_value_after' => $newValue, 'average_cost_after' => $newAverage,
            'source_type' => $sourceType, 'source_id' => $sourceId, 'source_line_id' => $sourceLineId,
            'created_by' => $actorId, 'occurred_at' => $ledger->occurred_at,
        ]);
    }
    private function divideRounded(string $numerator, string $denominator, int $scale): string
    {
        $raw = bcdiv($numerator, $denominator, $scale + 1);
        $half = '0.'.str_repeat('0', $scale).'5';
        return bcadd($raw, $half, $scale);
    }

    private function multiplyRounded(string $left, string $right, int $scale): string
    {
        $raw = bcmul($left, $right, $scale + 1);
        $half = '0.'.str_repeat('0', $scale).'5';
        return bcadd($raw, $half, $scale);
    }

}

