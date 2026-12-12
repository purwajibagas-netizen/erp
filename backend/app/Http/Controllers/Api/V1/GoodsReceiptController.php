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
            ->with(['purchaseOrder:id,document_no,supplier_id', 'purchaseOrder.supplier:id,code,name', 'warehouse:id,code,name', 'items.product:id,code,name'])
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
                if (!$product->is_active || !$product->is_stock_item || $product->tracking_type === 'serial') {
                    throw ValidationException::withMessages(['items' => 'Penerimaan serial belum tersedia; produk harus aktif dan merupakan item stok.']);
                }
                $batchId = isset($input['batch_id']) ? (int) $input['batch_id'] : null;
                $dimension = app(StockDimensionService::class)->getOrCreate(
                    $warehouse,
                    $product->id,
                    null,
                    (int) $request->user()->id,
                    batchId: $batchId,
                );
                $remaining = DecimalAmount::subtractQuantities($line->qty_ordered, $line->qty_received);
                if (DecimalAmount::compareQuantities($input['qty_received'], $remaining) > 0) {
                    throw ValidationException::withMessages(['items' => "Qty penerimaan melebihi sisa PO untuk produk {$product->code}."]);
                }
                $lines[] = ['line' => $line, 'product' => $product, 'quantity' => $input['qty_received'], 'batch_id' => $batchId, 'dimension' => $dimension];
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
                $quantity = $entry['quantity'];
                $line->increment('qty_received', $quantity);

                /** @var \App\Models\StockDimension $dimension */
                $dimension = $entry['dimension'];
                $receiptItem = GoodsReceiptItem::query()->create([
                    'goods_receipt_id' => $receipt->id,
                    'purchase_order_item_id' => $line->id,
                    'product_id' => $product->id,
                    'unit_id' => $line->unit_id,
                    'batch_id' => $entry['batch_id'],
                    'stock_dimension_id' => $dimension->id,
                    'qty_received' => $quantity,
                ]);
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
                $balance->increment('on_hand', $quantity);

                $eventId = (string) Str::uuid();
                StockLedger::query()->create([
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

            return $receipt->load(['purchaseOrder:id,document_no', 'warehouse:id,code,name', 'items.product:id,code,name', 'items.unit:id,code,name']);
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
