<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\OutboxMessage;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockBalance;
use App\Models\StockLedger;
use App\Models\StockTransfer;
use App\Models\StockTransferLine;
use App\Models\Warehouse;
use App\Services\Inventory\StockDimensionService;
use App\Support\DecimalAmount;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StockTransferController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('inventory.transfers.view');
        $query = StockTransfer::query()->with(['sourceWarehouse:id,branch_id,code,name', 'destinationWarehouse:id,branch_id,code,name', 'items.product:id,code,name', 'items.batch:id,product_id,batch_no,expiry_date', 'items.serial:id,product_id,serial_no', 'items.sourceLocation:id,warehouse_id,code,name', 'items.destinationLocation:id,warehouse_id,code,name', 'items.variant:id,sku,variant_name'])
            ->where(fn ($q) => $q->whereHas('sourceWarehouse', fn ($w) => $w->visibleTo($request->user()))
                ->orWhereHas('destinationWarehouse', fn ($w) => $w->visibleTo($request->user())));
        if ($request->filled('status')) $query->where('status', $request->string('status'));
        return $this->success($query->latest('id')->paginate(50));
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('inventory.transfers.manage');
        $data = $request->validate([
            'source_warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'destination_warehouse_id' => ['required', 'integer', 'different:source_warehouse_id', 'exists:warehouses,id'],
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'items.*.batch_id' => ['nullable', 'integer', 'exists:batches,id'],
            'items.*.serial_id' => ['nullable', 'integer', 'distinct', 'exists:serial_numbers,id'],
            'items.*.source_location_id' => ['nullable', 'integer', 'exists:warehouse_locations,id'],
            'items.*.destination_location_id' => ['nullable', 'integer', 'exists:warehouse_locations,id'],
            'items.*.quantity' => ['required', 'string', 'numeric', 'gt:0', 'decimal:0,6'],
        ]);
        abort_unless($request->user()->canAccessWarehouse((int) $data['source_warehouse_id']) && $request->user()->canAccessWarehouse((int) $data['destination_warehouse_id']), 403);

        $transfer = DB::transaction(function () use ($data, $request): StockTransfer {
            $ids = [(int) $data['source_warehouse_id'], (int) $data['destination_warehouse_id']];
            sort($ids);
            $warehouses = Warehouse::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $source = $warehouses->get((int) $data['source_warehouse_id']);
            $destination = $warehouses->get((int) $data['destination_warehouse_id']);
            if (!$source || !$destination || !$source->is_active || !$destination->is_active || !$source->branch?->is_active || !$destination->branch?->is_active) {
                throw ValidationException::withMessages(['warehouse_id' => 'Gudang asal dan tujuan beserta cabangnya harus aktif.']);
            }
            $lines = [];
            foreach ($data['items'] as $item) {
                $product = Product::query()->findOrFail($item['product_id']);
                if (!$product->is_active || !$product->is_stock_item) {
                    throw ValidationException::withMessages(['items' => 'Produk transfer harus aktif dan merupakan item stok.']);
                }
                $variantId = $item['variant_id'] ?? null;
                if ($variantId !== null && !ProductVariant::query()->whereKey($variantId)->where('product_id', $product->id)->where('is_active', true)->exists()) {
                    throw ValidationException::withMessages(['items' => 'Varian tidak aktif atau bukan milik produk.']);
                }
                $batchId = isset($item['batch_id']) ? (int) $item['batch_id'] : null;
                $serialId = isset($item['serial_id']) ? (int) $item['serial_id'] : null;
                $sourceLocationId = isset($item['source_location_id']) ? (int) $item['source_location_id'] : null;
                $destinationLocationId = isset($item['destination_location_id']) ? (int) $item['destination_location_id'] : null;
                if ($destinationLocationId !== null && !DB::table('warehouse_locations')->where('id', $destinationLocationId)->where('warehouse_id', $destination->id)->where('is_active', true)->exists()) {
                    throw ValidationException::withMessages(['items' => 'Lokasi tujuan harus aktif dan berada pada gudang tujuan transfer.']);
                }
                if ($product->tracking_type === 'serial') {
                    if ($serialId === null || $batchId !== null || DecimalAmount::compareQuantities($item['quantity'], '1.000000') !== 0) {
                        throw ValidationException::withMessages(['items' => 'Transfer serial harus menunjuk satu serial number dan kuantitas tepat satu.']);
                    }
                } elseif ($serialId !== null) {
                    throw ValidationException::withMessages(['items' => 'Serial number hanya dapat dipilih untuk produk serial-tracked.']);
                }
                if ($serialId !== null) {
                    $serial = DB::table('serial_numbers')->where('id', $serialId)->where('product_id', $product->id)->lockForUpdate()->first();
                    $dimension = $serial?->current_stock_dimension_id
                        ? DB::table('stock_dimensions')->where('id', $serial->current_stock_dimension_id)
                            ->where('warehouse_id', $source->id)->where('product_id', $product->id)
                            ->where('serial_id', $serialId)->first()
                        : null;
                    if (!$dimension || ($sourceLocationId !== null && (int) $dimension->location_id !== $sourceLocationId)) {
                        throw ValidationException::withMessages(['items' => 'Serial number tidak berada pada gudang dan lokasi asal transfer.']);
                    }
                    $sourceLocationId = $dimension->location_id === null ? null : (int) $dimension->location_id;
                } else {
                    app(StockDimensionService::class)->getOrCreate(
                        $source,
                        (int) $product->id,
                        $variantId,
                        (int) $request->user()->id,
                        locationId: $sourceLocationId,
                        batchId: $batchId,
                    );
                }
                $lines[] = [
                    'product_id' => $product->id,
                    'batch_id' => $batchId,
                    'serial_id' => $serialId,
                    'source_location_id' => $sourceLocationId,
                    'destination_location_id' => $destinationLocationId,
                    'variant_id' => $variantId,
                    'quantity' => $item['quantity'],
                ];
            }
            $transfer = StockTransfer::query()->create([
                'document_no' => 'ST-'.Str::uuid(), 'source_warehouse_id' => $source->id,
                'destination_warehouse_id' => $destination->id, 'status' => 'draft', 'created_by' => $request->user()->id,
            ]);
            $transfer->items()->createMany($lines);
            return $transfer->load(['sourceWarehouse:id,code,name', 'destinationWarehouse:id,code,name', 'items.product:id,code,name', 'items.variant:id,sku,variant_name']);
        }, 3);
        return $this->success(['stock_transfer' => $transfer], 201);
    }

    public function dispatch(Request $request, StockTransfer $stockTransfer): JsonResponse
    {
        Gate::authorize('inventory.transfers.manage');
        abort_unless($request->user()->canAccessWarehouse((int) $stockTransfer->source_warehouse_id), 403);
        $transfer = DB::transaction(function () use ($request, $stockTransfer): StockTransfer {
            $transfer = StockTransfer::query()->lockForUpdate()->with('items')->findOrFail($stockTransfer->id);
            if ($transfer->status !== 'draft') throw ValidationException::withMessages(['status' => 'Hanya transfer draft yang dapat dikirim.']);
            $source = Warehouse::query()->lockForUpdate()->findOrFail($transfer->source_warehouse_id);
            foreach ($transfer->items->sortBy(fn ($line) => sprintf('%020d-%020d-%020d', $line->product_id, $line->variant_id ?? 0, $line->id)) as $line) {
                $dimension = app(StockDimensionService::class)->getOrCreate(
                    $source,
                    (int) $line->product_id,
                    $line->variant_id,
                    (int) $request->user()->id,
                    locationId: $line->source_location_id,
                    batchId: $line->batch_id,
                    serialId: $line->serial_id,
                );
                app(\App\Services\Inventory\StockOpnameFreezeService::class)->assertDimensionMovable((int) $dimension->id);
                if ($line->serial_id !== null) {
                    $serial = DB::table('serial_numbers')->where('id', $line->serial_id)->lockForUpdate()->first();
                    if (!$serial || (int) $serial->current_stock_dimension_id !== (int) $dimension->id) {
                        throw ValidationException::withMessages(['items' => 'Serial number tidak lagi berada pada dimensi stok gudang asal.']);
                    }
                }
                $balance = StockBalance::query()->where('stock_dimension_id', $dimension->id)->lockForUpdate()->first();
                if (!$balance || DecimalAmount::compareQuantities($balance->available_quantity, $line->quantity) < 0) {
                    throw ValidationException::withMessages(['items' => 'Available stock tidak mencukupi untuk dispatch seluruh transfer.']);
                }
                $valuationMethod = DB::table('products')->where('id', $line->product_id)->value('valuation_method') ?? 'fifo';
                $valuationService = app(\App\Services\Inventory\FifoTransferCostService::class);
                $mwaService = app(\App\Services\Inventory\MwaValuationService::class);
                $valuationPlan = $valuationMethod === 'mwa'
                    ? $mwaService->planOutbound((int) $source->id, (int) $line->product_id, (string) $line->quantity)
                    : $valuationService->planDispatch((int) $dimension->id, (string) $line->quantity);
                $balance->increment('qty_in_transit', $line->quantity);
                if ($line->serial_id !== null) {
                    $serial = DB::table('serial_numbers')->where('id', $line->serial_id)->lockForUpdate()->first();
                    if (!$serial || (int) $serial->current_stock_dimension_id !== (int) $dimension->id) {
                        throw ValidationException::withMessages(['items' => 'Serial number tidak lagi berada pada dimensi gudang asal.']);
                    }
                    DB::table('serial_numbers')->where('id', $line->serial_id)->update([
                        'current_stock_dimension_id' => null,
                        'updated_by' => $request->user()->id,
                        'updated_at' => now(),
                    ]);
                }
                $eventId = (string) Str::uuid();
                $occurredAt = now();
                $ledger = StockLedger::query()->create([
                    'event_id' => $eventId, 'transaction_uuid' => $eventId, 'branch_id' => $source->branch_id,
                    'stock_dimension_id' => $dimension->id, 'warehouse_id' => $source->id, 'product_id' => $line->product_id,
                    'variant_id' => $line->variant_id, 'movement_type' => 'transfer_dispatch', 'quantity_delta' => '-'.$line->quantity,
                    'qty_in' => '0.000000', 'qty_out' => $line->quantity,
                    'unit_cost' => $valuationPlan['unit_cost'] ?? null, 'total_cost' => $valuationPlan['total_cost'] ?? null,
                    'source_type' => 'stock_transfer', 'source_id' => $transfer->id, 'source_line_id' => $line->id, 'source_reference' => $transfer->document_no,
                    'reason' => 'Dispatch transfer ke gudang '.$transfer->destination_warehouse_id,
                    'created_by' => $request->user()->id, 'occurred_at' => $occurredAt,
                    'transaction_date' => $occurredAt, 'posted_at' => $occurredAt,
                ]);
                app(\App\Services\Inventory\StockConditionBalanceService::class)->decreaseOnHand(
                    (int) $dimension->id, (string) $line->quantity, 'available',
                    'stock_transfer', (int) $transfer->id, (int) $line->id, (int) $request->user()->id,
                    ['leg' => 'dispatch'], true
                );
                if ($valuationMethod === 'mwa') {
                    $mwaService->recordTransferDispatch($valuationPlan, $ledger, (int) $transfer->id, (int) $line->id, (int) $request->user()->id);
                } elseif ($valuationPlan !== null) {
                    $valuationService->recordDispatch($valuationPlan, $ledger, (int) $transfer->id, (int) $line->id, (int) $request->user()->id);
                }
                DB::table('stock_transfer_legs')->insert([
                    'stock_transfer_id' => $transfer->id, 'transfer_line_id' => $line->id, 'leg_type' => 'DISPATCH',
                    'warehouse_id' => $source->id, 'quantity' => $line->quantity, 'stock_ledger_id' => $ledger->id,
                    'created_by' => $request->user()->id, 'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            $transfer->update(['status' => 'in_transit', 'dispatched_by' => $request->user()->id, 'dispatched_at' => now()]);
            OutboxMessage::query()->create([
                'event_id' => (string) Str::uuid(), 'event_type' => 'StockTransferDispatched', 'aggregate_type' => 'stock_transfer',
                'aggregate_id' => (string) $transfer->id, 'payload' => ['stock_transfer_id' => $transfer->id, 'document_no' => $transfer->document_no],
                'occurred_at' => now(), 'available_at' => now(),
            ]);
            return $transfer->load(['sourceWarehouse:id,code,name', 'destinationWarehouse:id,code,name', 'items.product:id,code,name', 'items.variant:id,sku,variant_name']);
        }, 3);
        return $this->success(['stock_transfer' => $transfer]);
    }

    public function receive(Request $request, StockTransfer $stockTransfer): JsonResponse
    {
        Gate::authorize('inventory.transfers.manage');
        abort_unless($request->user()->canAccessWarehouse((int) $stockTransfer->destination_warehouse_id), 403);
        $transfer = DB::transaction(function () use ($request, $stockTransfer): StockTransfer {
            $transfer = StockTransfer::query()->lockForUpdate()->with('items')->findOrFail($stockTransfer->id);
            if ($transfer->status !== 'in_transit') throw ValidationException::withMessages(['status' => 'Hanya transfer in-transit yang dapat diterima.']);
            $destination = Warehouse::query()->lockForUpdate()->findOrFail($transfer->destination_warehouse_id);
            $source = Warehouse::query()->lockForUpdate()->findOrFail($transfer->source_warehouse_id);
            foreach ($transfer->items->sortBy(fn ($line) => sprintf('%020d-%020d', $line->product_id, $line->variant_id ?? 0)) as $line) {
                $sourceDimension = app(StockDimensionService::class)->getOrCreate(
                    $source,
                    (int) $line->product_id,
                    $line->variant_id,
                    (int) $request->user()->id,
                    locationId: $line->source_location_id,
                    batchId: $line->batch_id,
                    serialId: $line->serial_id,
                );
                app(\App\Services\Inventory\StockOpnameFreezeService::class)->assertDimensionMovable((int) $sourceDimension->id);
                $transitBalance = StockBalance::query()->where('stock_dimension_id', $sourceDimension->id)->lockForUpdate()->first();
                if (!$transitBalance || DecimalAmount::compareQuantities((string) $transitBalance->qty_in_transit, (string) $line->quantity) < 0) {
                    throw ValidationException::withMessages(['items' => 'Saldo in-transit tidak mencukupi; receipt dibatalkan.']);
                }
                $valuationMethod = DB::table('products')->where('id', $line->product_id)->value('valuation_method') ?? 'fifo';
                $valuationService = app(\App\Services\Inventory\FifoTransferCostService::class);
                $mwaService = app(\App\Services\Inventory\MwaValuationService::class);
                $valuationPlan = $valuationMethod === 'mwa'
                    ? $mwaService->planTransferReceipt((int) $transfer->id, (int) $line->id, (string) $line->quantity)
                    : $valuationService->receiptPlan((int) $transfer->id, (int) $line->id, (string) $line->quantity);
                $transitBalance->decrement('qty_in_transit', $line->quantity);
                if ($line->serial_id !== null) {
                    $serial = DB::table('serial_numbers')->where('id', $line->serial_id)->lockForUpdate()->first();
                    if (!$serial || $serial->current_stock_dimension_id !== null) {
                        throw ValidationException::withMessages(['items' => 'Serial number sedang berada di gudang lain atau belum menyelesaikan perpindahan sebelumnya.']);
                    }
                }
                $destinationDimension = app(StockDimensionService::class)->getOrCreate(
                    $destination,
                    (int) $line->product_id,
                    $line->variant_id,
                    (int) $request->user()->id,
                    locationId: $line->destination_location_id,
                    batchId: $line->batch_id,
                    serialId: $line->serial_id,
                );
                app(\App\Services\Inventory\StockOpnameFreezeService::class)->assertDimensionMovable((int) $destinationDimension->id);
                $balance = StockBalance::query()->where('stock_dimension_id', $destinationDimension->id)->lockForUpdate()->first();
                if (!$balance) $balance = StockBalance::query()->create([
                    'stock_dimension_id' => $destinationDimension->id,
                    'warehouse_id' => $destination->id, 'product_id' => $line->product_id, 'variant_id' => $line->variant_id,
                    'variant_key' => $line->variant_id ?? 0, 'on_hand' => '0.000000',
                ]);
                if ($line->serial_id !== null) {
                    DB::table('serial_numbers')->where('id', $line->serial_id)->update([
                        'current_stock_dimension_id' => $destinationDimension->id,
                        'updated_by' => $request->user()->id,
                        'updated_at' => now(),
                    ]);
                }
                $eventId = (string) Str::uuid();
                $occurredAt = now();
                $ledger = StockLedger::query()->create([
                    'event_id' => $eventId, 'transaction_uuid' => $eventId, 'branch_id' => $destination->branch_id,
                    'stock_dimension_id' => $destinationDimension->id, 'warehouse_id' => $destination->id, 'product_id' => $line->product_id,
                    'variant_id' => $line->variant_id, 'movement_type' => 'transfer_receipt', 'quantity_delta' => $line->quantity,
                    'qty_in' => $line->quantity, 'qty_out' => '0.000000',
                    'unit_cost' => $valuationPlan['unit_cost'] ?? null, 'total_cost' => $valuationPlan['total_cost'] ?? null,
                    'source_type' => 'stock_transfer', 'source_id' => $transfer->id, 'source_line_id' => $line->id, 'source_reference' => $transfer->document_no,
                    'reason' => 'Receipt transfer dari gudang '.$transfer->source_warehouse_id,
                    'created_by' => $request->user()->id, 'occurred_at' => $occurredAt,
                    'transaction_date' => $occurredAt, 'posted_at' => $occurredAt,
                ]);
                app(\App\Services\Inventory\StockConditionBalanceService::class)->increaseOnHand(
                    (int) $destinationDimension->id, (string) $line->quantity, 'available',
                    'stock_transfer', (int) $transfer->id, (int) $line->id, (int) $request->user()->id,
                    ['leg' => 'receipt']
                );
                if ($valuationMethod === 'mwa') {
                    $mwaService->recordTransferReceipt($valuationPlan, $ledger, (int) $destination->id, (int) $line->product_id, (int) $request->user()->id, (int) $transfer->id, (int) $line->id);
                } elseif ($valuationPlan !== null) {
                    $valuationService->recordReceipt($valuationPlan, $ledger, (int) $destinationDimension->id, (int) $destination->branch_id, (int) $destination->id, (int) $transfer->id, (int) $line->id, (int) $request->user()->id);
                }
                DB::table('stock_transfer_legs')->insert([
                    'stock_transfer_id' => $transfer->id, 'transfer_line_id' => $line->id, 'leg_type' => 'RECEIPT',
                    'warehouse_id' => $destination->id, 'quantity' => $line->quantity, 'stock_ledger_id' => $ledger->id,
                    'created_by' => $request->user()->id, 'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            $transfer->update(['status' => 'received', 'received_by' => $request->user()->id, 'received_at' => now()]);
            OutboxMessage::query()->create([
                'event_id' => (string) Str::uuid(), 'event_type' => 'StockTransferReceived', 'aggregate_type' => 'stock_transfer',
                'aggregate_id' => (string) $transfer->id, 'payload' => ['stock_transfer_id' => $transfer->id, 'document_no' => $transfer->document_no],
                'occurred_at' => now(), 'available_at' => now(),
            ]);
            return $transfer->load(['sourceWarehouse:id,code,name', 'destinationWarehouse:id,code,name', 'items.product:id,code,name', 'items.variant:id,sku,variant_name']);
        }, 3);
        return $this->success(['stock_transfer' => $transfer]);
    }

    private function success(mixed $data, int $status = 200): JsonResponse
    {
        $meta = ['timestamp' => now()->toISOString()];
        if ($data instanceof LengthAwarePaginator) { $meta['pagination'] = ['current_page' => $data->currentPage(), 'per_page' => $data->perPage(), 'last_page' => $data->lastPage(), 'total' => $data->total()]; $data = $data->items(); }
        return response()->json(['success' => true, 'data' => $data, 'meta' => $meta], $status);
    }
}
