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
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'source_reference' => ['nullable', 'string', 'max:100'],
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
            if ($data['direction'] === 'out') {
                $updated = StockBalance::query()->whereKey($balance->id)->whereRaw('on_hand - qty_quarantine - qty_damaged >= reserved_quantity + ?', [$quantity])->decrement('on_hand', $quantity);
                if ($updated !== 1) {
                    throw ValidationException::withMessages(['quantity' => 'Stok tersedia tidak mencukupi setelah memperhitungkan reservation aktif.']);
                }
                $movementType = 'adjustment_out';
                $delta = '-'.$quantity;
            } else {
                $balance->increment('on_hand', $quantity);
                $movementType = 'adjustment_in';
                $delta = $quantity;
            }

            $eventId = (string) Str::uuid();
            $occurredAt = $data['occurred_at'] ?? now();
            return StockLedger::query()->create([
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
                'source_type' => 'manual_adjustment',
                'source_reference' => $data['source_reference'] ?? null,
                'reason' => $data['reason'],
                'created_by' => $request->user()->id,
                'occurred_at' => $occurredAt,
                'transaction_date' => $occurredAt,
                'posted_at' => now(),
            ]);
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
