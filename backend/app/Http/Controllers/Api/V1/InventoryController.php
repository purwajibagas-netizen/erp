<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockBalance;
use App\Models\StockLedger;
use App\Models\Warehouse;
use App\Services\Inventory\StockDimensionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InventoryController extends Controller
{
    public function balances(Request $request): JsonResponse
    {
        Gate::authorize('inventory.stock.view');
        $query = StockBalance::query()
            ->with(['warehouse:id,branch_id,code,name', 'product:id,code,name,base_unit_id', 'variant:id,sku,variant_name', 'dimension.location:id,warehouse_id,code,name,location_type', 'dimension.batch:id,product_id,batch_no,expiry_date', 'dimension.serial:id,product_id,serial_no,status'])
            ->whereHas('warehouse', fn ($warehouse) => $warehouse->visibleTo($request->user()));

        if ($request->filled('warehouse_id')) {
            $query->where('warehouse_id', $request->integer('warehouse_id'));
        }
        if ($request->filled('product_id')) {
            $query->where('product_id', $request->integer('product_id'));
        }

        return $this->success($query->orderBy('warehouse_id')->orderBy('product_id')->paginate(50));
    }

    public function ledger(Request $request): JsonResponse
    {
        Gate::authorize('inventory.stock.view');
        $query = StockLedger::query()
            ->with(['warehouse:id,branch_id,code,name', 'product:id,code,name', 'variant:id,sku,variant_name', 'dimension.location:id,warehouse_id,code,name,location_type', 'dimension.batch:id,product_id,batch_no,expiry_date', 'dimension.serial:id,product_id,serial_no,status', 'creator:id,name'])
            ->whereHas('warehouse', fn ($warehouse) => $warehouse->visibleTo($request->user()));

        if ($request->filled('warehouse_id')) {
            $query->where('warehouse_id', $request->integer('warehouse_id'));
        }
        if ($request->filled('product_id')) {
            $query->where('product_id', $request->integer('product_id'));
        }

        return $this->success($query->latest('id')->paginate(50));
    }

    public function reconciliation(Request $request): JsonResponse
    {
        Gate::authorize('inventory.stock.view');

        $ledgerTotals = DB::table('stock_ledger')
            ->select('stock_dimension_id')
            ->selectRaw('SUM(qty_in - qty_out) AS ledger_quantity')
            ->groupBy('stock_dimension_id');

        $reservationTotals = DB::table('stock_reservations')
            ->select('stock_dimension_id')
            ->selectRaw('SUM(qty_reserved - qty_fulfilled - qty_released) AS reservation_quantity')
            ->groupBy('stock_dimension_id');

        $receivedByTransferLine = DB::table('stock_ledger')
            ->select('source_line_id')
            ->selectRaw('SUM(qty_in) AS received_quantity')
            ->where('source_type', 'stock_transfer')
            ->where('movement_type', 'transfer_receipt')
            ->groupBy('source_line_id');

        $inTransitTotals = DB::table('stock_ledger as dispatch')
            ->leftJoinSub($receivedByTransferLine, 'received', function ($join): void {
                $join->on('received.source_line_id', '=', 'dispatch.source_line_id');
            })
            ->select('dispatch.stock_dimension_id')
            ->selectRaw('SUM(dispatch.qty_out - COALESCE(received.received_quantity, 0)) AS in_transit_quantity')
            ->where('dispatch.source_type', 'stock_transfer')
            ->where('dispatch.movement_type', 'transfer_dispatch')
            ->groupBy('dispatch.stock_dimension_id');

        $query = DB::table('stock_dimensions as dimensions')
            ->leftJoin('stock_balances as balances', 'balances.stock_dimension_id', '=', 'dimensions.id')
            ->leftJoinSub($ledgerTotals, 'ledger_totals', function ($join): void {
                $join->on('ledger_totals.stock_dimension_id', '=', 'dimensions.id');
            })
            ->leftJoinSub($reservationTotals, 'reservation_totals', function ($join): void {
                $join->on('reservation_totals.stock_dimension_id', '=', 'dimensions.id');
            })
            ->leftJoinSub($inTransitTotals, 'in_transit_totals', function ($join): void {
                $join->on('in_transit_totals.stock_dimension_id', '=', 'dimensions.id');
            })
            ->join('warehouses', 'warehouses.id', '=', 'dimensions.warehouse_id')
            ->join('products', 'products.id', '=', 'dimensions.product_id')
            ->whereIn('dimensions.warehouse_id', Warehouse::query()->visibleTo($request->user())->select('id'))
            ->select([
                'dimensions.id as id',
                'dimensions.id as stock_dimension_id',
                'dimensions.branch_id',
                'dimensions.warehouse_id',
                'warehouses.code as warehouse_code',
                'warehouses.name as warehouse_name',
                'dimensions.product_id',
                'products.code as product_code',
                'products.name as product_name',
                'dimensions.variant_id',
                'dimensions.location_id',
                'dimensions.batch_id',
                'dimensions.serial_id',
                'balances.id as stock_balance_id',
            ])
            ->selectRaw('COALESCE(balances.on_hand, 0) AS on_hand')
            ->selectRaw('COALESCE(ledger_totals.ledger_quantity, 0) AS ledger_quantity')
            ->selectRaw('COALESCE(balances.on_hand, 0) - COALESCE(ledger_totals.ledger_quantity, 0) AS discrepancy')
            ->selectRaw('COALESCE(balances.reserved_quantity, 0) AS reserved_quantity')
            ->selectRaw('COALESCE(reservation_totals.reservation_quantity, 0) AS reservation_quantity')
            ->selectRaw('COALESCE(balances.reserved_quantity, 0) - COALESCE(reservation_totals.reservation_quantity, 0) AS reserved_discrepancy')
            ->selectRaw('COALESCE(balances.qty_in_transit, 0) AS qty_in_transit')
            ->selectRaw('COALESCE(in_transit_totals.in_transit_quantity, 0) AS transfer_in_transit_quantity')
            ->selectRaw('COALESCE(balances.qty_in_transit, 0) - COALESCE(in_transit_totals.in_transit_quantity, 0) AS in_transit_discrepancy')
            ->whereRaw('(COALESCE(balances.on_hand, 0) <> COALESCE(ledger_totals.ledger_quantity, 0)
                OR COALESCE(balances.reserved_quantity, 0) <> COALESCE(reservation_totals.reservation_quantity, 0)
                OR COALESCE(balances.qty_in_transit, 0) <> COALESCE(in_transit_totals.in_transit_quantity, 0))');

        if ($request->filled('warehouse_id')) {
            $query->where('dimensions.warehouse_id', $request->integer('warehouse_id'));
        }
        if ($request->filled('product_id')) {
            $query->where('dimensions.product_id', $request->integer('product_id'));
        }

        return $this->success($query->orderBy('dimensions.warehouse_id')->orderBy('dimensions.product_id')->orderBy('dimensions.id')->paginate(50));
    }


    public function valuationReconciliation(Request $request): JsonResponse
    {
        Gate::authorize('inventory.stock.view');

        $layerTotals = DB::table('inventory_cost_layers')
            ->select('stock_dimension_id')
            ->selectRaw('SUM(remaining_quantity) AS valued_quantity')
            ->selectRaw('SUM(remaining_quantity * unit_cost_base) AS remaining_value_base')
            ->where('status', 'open')
            ->groupBy('stock_dimension_id');

        $pendingReceiptTotals = DB::table('goods_receipt_items as items')
            ->join('goods_receipts as receipts', 'receipts.id', '=', 'items.goods_receipt_id')
            ->select('items.stock_dimension_id')
            ->selectRaw('SUM(items.qty_received - items.valuation_resolved_qty) AS pending_receipt_quantity')
            ->where('receipts.status', 'posted')
            ->whereNotNull('items.stock_dimension_id')
            ->whereRaw('items.qty_received > items.valuation_resolved_qty')
            ->groupBy('items.stock_dimension_id');

        $query = DB::table('stock_dimensions as dimensions')
            ->join('warehouses', 'warehouses.id', '=', 'dimensions.warehouse_id')
            ->join('products', 'products.id', '=', 'dimensions.product_id')
            ->leftJoin('stock_balances as balances', 'balances.stock_dimension_id', '=', 'dimensions.id')
            ->leftJoinSub($layerTotals, 'layers', fn ($join) => $join->on('layers.stock_dimension_id', '=', 'dimensions.id'))
            ->leftJoinSub($pendingReceiptTotals, 'pending', fn ($join) => $join->on('pending.stock_dimension_id', '=', 'dimensions.id'))
            ->whereIn('dimensions.warehouse_id', Warehouse::query()->visibleTo($request->user())->select('id'))
            ->select([
                'dimensions.id as stock_dimension_id', 'dimensions.branch_id', 'dimensions.warehouse_id',
                'warehouses.code as warehouse_code', 'warehouses.name as warehouse_name',
                'dimensions.product_id', 'products.code as product_code', 'products.name as product_name',
                'products.valuation_method', 'dimensions.variant_id', 'dimensions.location_id',
                'dimensions.batch_id', 'dimensions.serial_id',
            ])
            ->selectRaw('COALESCE(balances.on_hand, 0) AS on_hand_quantity')
            ->selectRaw('COALESCE(layers.valued_quantity, 0) AS valued_quantity')
            ->selectRaw('COALESCE(balances.on_hand, 0) - COALESCE(layers.valued_quantity, 0) AS unvalued_or_overvalued_quantity_gap')
            ->selectRaw('COALESCE(pending.pending_receipt_quantity, 0) AS pending_receipt_quantity')
            ->selectRaw('COALESCE(layers.remaining_value_base, 0) AS remaining_value_base');

        if ($request->filled('warehouse_id')) $query->where('dimensions.warehouse_id', $request->integer('warehouse_id'));
        if ($request->filled('product_id')) $query->where('dimensions.product_id', $request->integer('product_id'));

        return $this->success($query->orderBy('dimensions.warehouse_id')->orderBy('dimensions.product_id')->orderBy('dimensions.id')->paginate(50));
    }
    public function mwaValuationScopes(Request $request): JsonResponse
    {
        Gate::authorize('inventory.stock.view');
        $query = DB::table('inventory_mwa_balances as balances')
            ->join('warehouses', 'warehouses.id', '=', 'balances.warehouse_id')
            ->join('products', 'products.id', '=', 'balances.product_id')
            ->whereIn('balances.warehouse_id', Warehouse::query()->visibleTo($request->user())->select('id'))
            ->select([
                'balances.warehouse_id', 'warehouses.code as warehouse_code', 'warehouses.name as warehouse_name',
                'balances.product_id', 'products.code as product_code', 'products.name as product_name',
                'balances.quantity_on_hand', 'balances.inventory_value_base', 'balances.average_unit_cost_base',
                'balances.updated_at',
            ]);
        if ($request->filled('warehouse_id')) $query->where('balances.warehouse_id', $request->integer('warehouse_id'));
        if ($request->filled('product_id')) $query->where('balances.product_id', $request->integer('product_id'));
        return $this->success($query->orderBy('balances.warehouse_id')->orderBy('balances.product_id')->paginate(50));
    }

    public function adjust(Request $request): JsonResponse
    {
        Gate::authorize('inventory.stock.manage');
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'batch_id' => ['nullable', 'integer', 'exists:batches,id'],
            'location_id' => ['nullable', 'integer', 'exists:warehouse_locations,id'],
            'direction' => ['required', 'in:in,out'],
            'quantity' => ['required', 'string', 'numeric', 'gt:0', 'decimal:0,6'],
            'unit_cost_base' => ['required_if:direction,in', 'nullable', 'string', 'numeric', 'min:0', 'decimal:0,8'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'source_reference' => ['required_if:direction,in', 'nullable', 'string', 'min:3', 'max:100'],
            'occurred_at' => ['sometimes', 'date'],
        ]);

        abort_unless($request->user()->canAccessWarehouse((int) $data['warehouse_id']), 403);

        $ledger = DB::transaction(function () use ($data, $request): StockLedger {
            // Serialize movements per warehouse to avoid lost updates and duplicate balance creation.
            $warehouse = Warehouse::query()->lockForUpdate()->findOrFail($data['warehouse_id']);
            $product = Product::query()->lockForUpdate()->findOrFail($data['product_id']);

            if (!$warehouse->is_active || !$warehouse->branch->is_active || !$product->is_active || !$product->is_stock_item) {
                throw ValidationException::withMessages(['product_id' => 'Gudang, cabang, dan produk stok harus aktif.']);
            }
            if ($product->tracking_type === 'serial') {
                throw ValidationException::withMessages(['product_id' => 'Penyesuaian produk serial belum tersedia karena kebijakan lifecycle serial belum ditetapkan.']);
            }

            $variantId = $data['variant_id'] ?? null;
            if ($variantId !== null) {
                $variant = ProductVariant::query()->whereKey($variantId)->where('product_id', $product->id)->where('is_active', true)->first();
                if (!$variant) {
                    throw ValidationException::withMessages(['variant_id' => 'Varian tidak aktif atau bukan milik produk yang dipilih.']);
                }
            }

            $dimension = app(StockDimensionService::class)->getOrCreate(
                $warehouse,
                $product->id,
                $variantId,
                (int) $request->user()->id,
                locationId: isset($data['location_id']) ? (int) $data['location_id'] : null,
                batchId: isset($data['batch_id']) ? (int) $data['batch_id'] : null,
            );
            app(\App\Services\Inventory\StockOpnameFreezeService::class)->assertDimensionMovable((int) $dimension->id);
            $balance = StockBalance::query()->where('stock_dimension_id', $dimension->id)
                ->lockForUpdate()->first();

            if (!$balance) {
                $balance = StockBalance::query()->create([
                    'stock_dimension_id' => $dimension->id,
                    'warehouse_id' => $warehouse->id,
                    'product_id' => $product->id,
                    'variant_id' => $variantId,
                    'variant_key' => $variantId ?? 0,
                    'on_hand' => '0.000000',
                ]);
            }

            $quantity = $data['quantity'];
            $valuationMethod = $product->valuation_method ?? 'fifo';
            $valuationService = app(\App\Services\Inventory\FifoCostLayerConsumptionService::class);
            $mwaService = app(\App\Services\Inventory\MwaValuationService::class);
            if ($data['direction'] === 'in' && (!isset($data['unit_cost_base']) || !isset($data['source_reference']))) {
                throw ValidationException::withMessages(['unit_cost_base' => 'Biaya per unit dan referensi dokumen sumber wajib diisi untuk penyesuaian stok masuk.']);
            }
            $valuationPlan = $data['direction'] === 'out'
                ? ($valuationMethod === 'mwa'
                    ? $mwaService->planOutbound((int) $warehouse->id, (int) $product->id, (string) $quantity)
                    : $valuationService->planForOutbound((int) $dimension->id, (string) $quantity))
                : null;
            $inboundUnitCost = $data['direction'] === 'in' ? (string) $data['unit_cost_base'] : null;
            $inboundTotalCost = $inboundUnitCost !== null
                ? bcadd(bcmul((string) $quantity, $inboundUnitCost, 5), '0.00005', 4)
                : null;
            if ($data['direction'] === 'out') {
                $movementType = 'adjustment_out';
                $delta = '-'.$quantity;
            } else {
                $movementType = 'adjustment_in';
                $delta = $quantity;
            }

            $eventId = (string) Str::uuid();
            $occurredAt = $data['occurred_at'] ?? now();
            $movement = StockLedger::query()->create([
                'event_id' => $eventId,
                'transaction_uuid' => $eventId,
                'branch_id' => $warehouse->branch_id,
                'stock_dimension_id' => $dimension->id,
                'warehouse_id' => $warehouse->id,
                'product_id' => $product->id,
                'variant_id' => $variantId,
                'movement_type' => $movementType,
                'quantity_delta' => $delta,
                'qty_in' => $data['direction'] === 'in' ? $quantity : '0.000000',
                'qty_out' => $data['direction'] === 'out' ? $quantity : '0.000000',
                'unit_cost' => $valuationPlan['unit_cost'] ?? $inboundUnitCost,
                'total_cost' => $valuationPlan['total_cost'] ?? $inboundTotalCost,
                'source_type' => 'manual_adjustment',
                'source_reference' => $data['source_reference'] ?? null,
                'reason' => $data['reason'],
                'created_by' => $request->user()->id,
                'occurred_at' => $occurredAt,
                'transaction_date' => $occurredAt,
                'posted_at' => now(),
            ]);
            $conditionService = app(\App\Services\Inventory\StockConditionBalanceService::class);
            if ($data['direction'] === 'in') {
                $conditionService->increaseOnHand((int) $dimension->id, (string) $quantity, 'available', 'stock_ledger', (int) $movement->id, null, (int) $request->user()->id, ['movement_type' => $movementType]);
            } else {
                $conditionService->decreaseOnHand((int) $dimension->id, (string) $quantity, 'available', 'stock_ledger', (int) $movement->id, null, (int) $request->user()->id, ['movement_type' => $movementType], true);
            }
            if ($data['direction'] === 'in' && $valuationMethod === 'mwa') {
                $mwaService->receive((int) $warehouse->id, (int) $product->id, (string) $quantity, (string) $inboundTotalCost, (int) $request->user()->id, 'manual_adjustment', (int) $movement->id, null, ledger: $movement, movementType: 'adjustment_in');
            } elseif ($data['direction'] === 'in') {
                $unitCost = $inboundUnitCost;
                $layer = \App\Models\InventoryCostLayer::query()->create([
                    'receipt_cost_resolution_id' => null, 'goods_receipt_item_id' => null,
                    'stock_dimension_id' => $dimension->id, 'product_id' => $product->id,
                    'branch_id' => $warehouse->branch_id, 'warehouse_id' => $warehouse->id,
                    'layer_date' => $occurredAt, 'received_quantity' => $quantity,
                    'remaining_quantity' => $quantity, 'unit_cost_base' => $unitCost,
                    'original_total_cost_base' => $inboundTotalCost, 'status' => 'open',
                ]);
                \App\Models\InventoryCostLayerMovement::query()->create([
                    'event_id' => (string) Str::uuid(), 'cost_layer_id' => $layer->id,
                    'stock_ledger_id' => $movement->id, 'movement_type' => 'adjustment_in',
                    'quantity_in' => $quantity, 'quantity_out' => '0.000000',
                    'unit_cost_base' => $unitCost, 'total_cost_base' => $inboundTotalCost,
                    'source_type' => 'manual_adjustment', 'source_id' => $movement->id,
                    'created_by' => $request->user()->id, 'occurred_at' => $occurredAt,
                ]);
            } elseif ($valuationPlan !== null && $valuationMethod === 'mwa') {
                $mwaService->recordOutbound($valuationPlan, $movement, (int) $request->user()->id, 'manual_adjustment', (int) $movement->id, null, 'adjustment_out');
            } elseif ($valuationPlan !== null) {
                $valuationService->recordOutboundConsumption($valuationPlan, $movement, (int) $request->user()->id, 'manual_adjustment', (int) $movement->id, null, 'adjustment_out');
            }
            return $movement;
        }, 3);

        return $this->success(['stock_movement' => $ledger->load(['warehouse:id,code,name', 'product:id,code,name', 'variant:id,sku,variant_name'])], 201);
    }
    private function success(mixed $data, int $status = 200): JsonResponse
    {
        $meta = ['timestamp' => now()->toISOString()];
        if ($data instanceof LengthAwarePaginator) {
            $meta['pagination'] = ['current_page' => $data->currentPage(), 'per_page' => $data->perPage(), 'last_page' => $data->lastPage(), 'total' => $data->total()];
            $data = $data->items();
        }
        return response()->json(['success' => true, 'data' => $data, 'meta' => $meta], $status);
    }

}
