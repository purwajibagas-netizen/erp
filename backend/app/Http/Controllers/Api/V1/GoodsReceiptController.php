<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\OutboxMessage;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\StockBalance;
use App\Models\StockLedger;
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

class GoodsReceiptController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('purchasing.receipts.view');
        $query = GoodsReceipt::query()
            ->with(['purchaseOrder:id,document_no,supplier_id', 'purchaseOrder.supplier:id,code,name', 'warehouse:id,code,name', 'items.product:id,code,name,tracking_type,valuation_method', 'items.batch:id,product_id,batch_no,expiry_date', 'items.serial:id,product_id,serial_no', 'items.serialLinks.serial:id,product_id,serial_no', 'items.serialLinks.stockDimension:id,warehouse_id,serial_id', 'items.serialLinks.matchAllocation', 'items.stockDimension:id,canonical_key,location_id,batch_id'])
            ->whereHas('warehouse', fn ($warehouse) => $warehouse->visibleTo($request->user()));

        if ($request->filled('purchase_order_id')) {
            $query->where('purchase_order_id', $request->integer('purchase_order_id'));
        }

        return $this->success($query->latest('id')->paginate(50));
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('purchasing.receipts.manage');
        $data = $request->validate([
            'purchase_order_id' => ['required', 'integer', 'exists:purchase_orders,id'],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'received_at' => ['required', 'date'],
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.purchase_order_item_id' => ['required', 'integer', 'distinct', 'exists:purchase_order_items,id'],
            'items.*.qty_received' => ['required', 'string', 'numeric', 'gt:0', 'decimal:0,6'],
            'items.*.batch_id' => ['nullable', 'integer', 'exists:batches,id'],
            'items.*.location_id' => ['nullable', 'integer', 'exists:warehouse_locations,id'],
            'items.*.serial_ids' => ['nullable', 'array', 'min:1', 'max:1000'],
            'items.*.serial_ids.*' => ['required', 'integer', 'distinct', 'exists:serial_numbers,id'],
        ]);

        abort_unless($request->user()->canAccessWarehouse((int) $data['warehouse_id']), 403);

        $receipt = DB::transaction(function () use ($data, $request): GoodsReceipt {
            $order = PurchaseOrder::query()->lockForUpdate()->with('items')->findOrFail($data['purchase_order_id']);
            abort_unless($request->user()->isSuperAdmin() || $request->user()->canAccessBranch((int) $order->branch_id), 403);
            if (!in_array($order->status, ['approved', 'partially_received'], true)) {
                throw ValidationException::withMessages(['purchase_order_id' => 'Goods Receipt hanya dapat dibuat dari Purchase Order yang sudah approved atau partially received.']);
            }

            $warehouse = Warehouse::query()->lockForUpdate()->with('branch')->findOrFail($data['warehouse_id']);
            if (!$warehouse->is_active || !$warehouse->branch?->is_active || (int) $warehouse->branch_id !== (int) $order->branch_id) {
                throw ValidationException::withMessages(['warehouse_id' => 'Gudang harus aktif dan berada pada cabang Purchase Order.']);
            }

            $lines = [];
            foreach ($data['items'] as $input) {
                $line = PurchaseOrderItem::query()->where('purchase_order_id', $order->id)->lockForUpdate()->find($input['purchase_order_item_id']);
                if (!$line) {
                    throw ValidationException::withMessages(['items' => 'Baris item harus berasal dari Purchase Order yang dipilih.']);
                }
                $product = Product::query()->findOrFail($line->product_id);
                if (!$product->is_active || !$product->is_stock_item) {
                    throw ValidationException::withMessages(['items' => 'Produk penerimaan harus aktif dan merupakan item stok.']);
                }
                $batchId = isset($input['batch_id']) ? (int) $input['batch_id'] : null;
                $locationId = isset($input['location_id']) ? (int) $input['location_id'] : null;
                $serialIds = array_values(array_unique(array_map('intval', $input['serial_ids'] ?? [])));
                $remaining = DecimalAmount::subtractQuantities($line->qty_ordered, $line->qty_received);
                if (DecimalAmount::compareQuantities($input['qty_received'], $remaining) > 0) {
                    throw ValidationException::withMessages(['items' => "Qty penerimaan melebihi sisa PO untuk produk {$product->code}."]);
                }

                if ($product->tracking_type === 'serial') {
                    if ($batchId !== null) {
                        throw ValidationException::withMessages(['items' => 'Untuk produk serial, batch ditentukan dari batch yang melekat pada setiap serial number.']);
                    }
                    if (DecimalAmount::compareQuantities($input['qty_received'], (string) count($serialIds)) !== 0 || count($serialIds) === 0) {
                        throw ValidationException::withMessages(['items' => 'Qty diterima harus sama dengan jumlah serial number yang dipilih.']);
                    }

                    $serials = DB::table('serial_numbers')->whereIn('id', $serialIds)->orderBy('id')->lockForUpdate()->get();
                    if ($serials->count() !== count($serialIds)) {
                        throw ValidationException::withMessages(['items' => 'Satu atau lebih serial number tidak ditemukan.']);
                    }
                    $units = [];
                    foreach ($serials as $serial) {
                        if ((int) $serial->product_id !== (int) $product->id || $serial->current_stock_dimension_id !== null) {
                            throw ValidationException::withMessages(['items' => 'Serial number harus milik produk dan belum berada pada dimensi stok mana pun.']);
                        }
                        $serialBatchId = $serial->batch_id === null ? null : (int) $serial->batch_id;
                        $dimension = app(StockDimensionService::class)->getOrCreate(
                            $warehouse,
                            $product->id,
                            null,
                            (int) $request->user()->id,
                            locationId: $locationId,
                            batchId: $serialBatchId,
                            serialId: (int) $serial->id,
                        );
                        $units[] = [
                            'quantity' => '1.000000',
                            'batch_id' => $serialBatchId,
                            'dimension' => $dimension,
                            'serial_id' => (int) $serial->id,
                        ];
                    }
                    $lines[] = ['line' => $line, 'product' => $product, 'quantity' => $input['qty_received'], 'units' => $units];
                } else {
                    if ($serialIds !== []) {
                        throw ValidationException::withMessages(['items' => 'Serial number hanya boleh dipilih untuk produk serial-tracked.']);
                    }
                    $dimension = app(StockDimensionService::class)->getOrCreate(
                        $warehouse,
                        $product->id,
                        null,
                        (int) $request->user()->id,
                        locationId: $locationId,
                        batchId: $batchId,
                    );
                    $lines[] = [
                        'line' => $line,
                        'product' => $product,
                        'quantity' => $input['qty_received'],
                        'units' => [[
                            'quantity' => $input['qty_received'],
                            'batch_id' => $batchId,
                            'dimension' => $dimension,
                            'serial_id' => null,
                        ]],
                    ];
                }
            }

            $receipt = GoodsReceipt::query()->create([
                'document_no' => 'GR-'.Str::uuid(),
                'purchase_order_id' => $order->id,
                'branch_id' => $order->branch_id,
                'warehouse_id' => $warehouse->id,
                'received_at' => $data['received_at'],
                'status' => 'posted',
                'created_by' => $request->user()->id,
            ]);

            foreach ($lines as $entry) {
                /** @var PurchaseOrderItem $line */
                $line = $entry['line'];
                /** @var Product $product */
                $product = $entry['product'];
                $line->increment('qty_received', $entry['quantity']);
                $serialTracked = $product->tracking_type === 'serial';
                $receiptUnits = [];
                if ($serialTracked) {
                    $receiptItem = GoodsReceiptItem::query()->create([
                        'goods_receipt_id' => $receipt->id,
                        'purchase_order_item_id' => $line->id,
                        'product_id' => $product->id,
                        'unit_id' => $line->unit_id,
                        'batch_id' => null,
                        'serial_id' => count($entry['units']) === 1 ? $entry['units'][0]['serial_id'] : null,
                        'stock_dimension_id' => null,
                        'qty_received' => $entry['quantity'],
                    ]);
                    foreach ($entry['units'] as $unit) {
                        DB::table('goods_receipt_item_serials')->insert([
                            'goods_receipt_item_id' => $receiptItem->id,
                            'serial_id' => $unit['serial_id'],
                            'stock_dimension_id' => $unit['dimension']->id,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                        $receiptUnits[] = ['receipt_item' => $receiptItem, 'unit' => $unit];
                    }
                } else {
                    $unit = $entry['units'][0];
                    $receiptItem = GoodsReceiptItem::query()->create([
                        'goods_receipt_id' => $receipt->id,
                        'purchase_order_item_id' => $line->id,
                        'product_id' => $product->id,
                        'unit_id' => $line->unit_id,
                        'batch_id' => $unit['batch_id'],
                        'stock_dimension_id' => $unit['dimension']->id,
                        'qty_received' => $entry['quantity'],
                    ]);
                    $receiptUnits[] = ['receipt_item' => $receiptItem, 'unit' => $unit];
                }

                foreach ($receiptUnits as $receiptUnit) {
                    $receiptItem = $receiptUnit['receipt_item'];
                    $unit = $receiptUnit['unit'];
                    /** @var \\App\\Models\\StockDimension $dimension */
                    $dimension = $unit['dimension'];
                    app(\App\Services\Inventory\StockOpnameFreezeService::class)->assertDimensionMovable((int) $dimension->id);
                    $quantity = $unit['quantity'];
                    $balance = StockBalance::query()->where('stock_dimension_id', $dimension->id)->lockForUpdate()->first();
                    if (!$balance) {
                        $balance = StockBalance::query()->create([
                            'stock_dimension_id' => $dimension->id,
                            'warehouse_id' => $warehouse->id,
                            'product_id' => $product->id,
                            'variant_id' => null,
                            'variant_key' => 0,
                            'on_hand' => '0.000000',
                        ]);
                    }
                    if ($unit['serial_id'] !== null) {
                        DB::table('serial_numbers')->where('id', $unit['serial_id'])->update([
                            'current_stock_dimension_id' => $dimension->id,
                            'updated_by' => $request->user()->id,
                            'updated_at' => now(),
                        ]);
                    }

                    $eventId = (string) Str::uuid();
                    $ledger = StockLedger::query()->create([
                        'event_id' => $eventId,
                        'transaction_uuid' => $eventId,
                        'branch_id' => $order->branch_id,
                        'stock_dimension_id' => $dimension->id,
                        'warehouse_id' => $warehouse->id,
                        'product_id' => $product->id,
                        'variant_id' => null,
                        'movement_type' => 'goods_receipt',
                        'quantity_delta' => $quantity,
                        'qty_in' => $quantity,
                        'qty_out' => '0.000000',
                        'source_type' => 'goods_receipt',
                        'source_id' => $receipt->id,
                        'source_line_id' => $receiptItem->id,
                        'source_reference' => $receipt->document_no,
                        'reason' => 'Penerimaan dari Purchase Order '.$order->document_no,
                        'created_by' => $request->user()->id,
                        'occurred_at' => $data['received_at'],
                        'transaction_date' => $data['received_at'],
                        'posted_at' => now(),
                    ]);
                    app(\App\Services\Inventory\StockConditionBalanceService::class)->increaseOnHand(
                        (int) $dimension->id, (string) $quantity, 'available', 'goods_receipt',
                        (int) $receipt->id, (int) $receiptItem->id, (int) $request->user()->id
                    );
                }
            }

            $order->load('items');
            $fullyReceived = $order->items->every(fn (PurchaseOrderItem $line): bool => DecimalAmount::compareQuantities($line->qty_received, $line->qty_ordered) >= 0);
            $order->update(['status' => $fullyReceived ? 'received' : 'partially_received']);

            OutboxMessage::query()->create([
                'event_id' => (string) Str::uuid(),
                'event_type' => 'GoodsReceiptPosted',
                'aggregate_type' => 'goods_receipt',
                'aggregate_id' => (string) $receipt->id,
                'payload' => [
                    'goods_receipt_id' => $receipt->id,
                    'document_no' => $receipt->document_no,
                    'purchase_order_id' => $order->id,
                    'branch_id' => $order->branch_id,
                    'warehouse_id' => $warehouse->id,
                ],
                'occurred_at' => now(),
                'available_at' => now(),
            ]);

            return $receipt->load(['purchaseOrder:id,document_no', 'warehouse:id,code,name', 'items.product:id,code,name', 'items.unit:id,code,name', 'items.batch:id,product_id,batch_no,expiry_date', 'items.stockDimension:id,canonical_key,location_id,batch_id', 'items.serialLinks.serial:id,product_id,serial_no', 'items.serialLinks.stockDimension:id,warehouse_id,serial_id']);
        }, 3);

        return $this->success(['goods_receipt' => $receipt], 201);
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
