<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DeliveryOrder;
use App\Models\DeliveryOrderItem;
use App\Models\OutboxMessage;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\StockBalance;
use App\Models\StockLedger;
use App\Models\StockReservation;
use App\Models\Warehouse;
use App\Support\DecimalAmount;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DeliveryOrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('sales.delivery-orders.view');
        $query = DeliveryOrder::query()
            ->with(['salesOrder:id,document_no', 'customer:id,code,name', 'warehouse:id,code,name', 'items.product:id,code,name'])
            ->whereHas('warehouse', fn ($warehouse) => $warehouse->visibleTo($request->user()));

        if ($request->filled('sales_order_id')) {
            $query->where('sales_order_id', $request->integer('sales_order_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        return $this->success($query->latest('id')->paginate(50));
    }

    public function show(Request $request, DeliveryOrder $deliveryOrder): JsonResponse
    {
        Gate::authorize('sales.delivery-orders.view');
        abort_unless($request->user()->canAccessBranch((int) $deliveryOrder->branch_id), 403);
        abort_unless($request->user()->canAccessWarehouse((int) $deliveryOrder->warehouse_id), 403);

        return $this->success(['delivery_order' => $deliveryOrder->load([
            'salesOrder:id,document_no',
            'customer:id,code,name',
            'branch:id,code,name',
            'warehouse:id,code,name',
            'items.product:id,code,name',
            'items.variant:id,sku,variant_name',
            'items.unit:id,code,name',
            'items.salesOrderItem:id,sales_order_id,line_no,qty_ordered,qty_reserved,qty_delivered',
        ])]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('sales.delivery-orders.manage');
        $data = $request->validate([
            'sales_order_id' => ['required', 'integer', 'exists:sales_orders,id'],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'delivery_date' => ['required', 'date'],
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.sales_order_item_id' => ['required', 'integer', 'exists:sales_order_items,id'],
            'items.*.stock_reservation_id' => ['nullable', 'integer', 'distinct', 'exists:stock_reservations,id'],
            'items.*.qty' => ['required', 'string', 'numeric', 'gt:0', 'decimal:0,6'],
        ]);

        abort_unless($request->user()->canAccessWarehouse((int) $data['warehouse_id']), 403);

        $deliveryOrder = DB::transaction(function () use ($data, $request): DeliveryOrder {
            $warehouse = Warehouse::query()->lockForUpdate()->with('branch')->findOrFail($data['warehouse_id']);
            $order = SalesOrder::query()->lockForUpdate()->findOrFail($data['sales_order_id']);
            abort_unless($request->user()->isSuperAdmin() || $request->user()->canAccessBranch((int) $order->branch_id), 403);

            if (!$warehouse->is_active || !$warehouse->branch?->is_active || (int) $warehouse->branch_id !== (int) $order->branch_id) {
                throw ValidationException::withMessages(['warehouse_id' => 'Gudang harus aktif dan berada pada cabang Sales Order.']);
            }

            $prepared = [];
            foreach ($data['items'] as $input) {
                $line = SalesOrderItem::query()
                    ->where('sales_order_id', $order->id)
                    ->whereKey($input['sales_order_item_id'])
                    ->lockForUpdate()
                    ->first();
                if (!$line) {
                    throw ValidationException::withMessages(['items' => 'Setiap baris DO harus berasal dari Sales Order yang dipilih.']);
                }

                $product = Product::query()->findOrFail($line->product_id);
                if (!$product->is_active || !$product->is_stock_item) {
                    throw ValidationException::withMessages(['items' => 'Produk harus aktif dan merupakan item stok.']);
                }

                if ($product->tracking_type !== 'none' && empty($input['stock_reservation_id'])) {
                    throw ValidationException::withMessages(['items' => 'Produk batch/serial harus menunjuk stock_reservation_id agar dimensi stok yang dipenuhi eksplisit.']);
                }

                $reservationQuery = StockReservation::query()
                    ->where('source_type', 'sales_order')
                    ->where('source_id', $order->id)
                    ->where('source_line_id', $line->id)
                    ->where('warehouse_id', $warehouse->id)
                    ->where('product_id', $product->id)
                    ->where('variant_key', $line->variant_id ?? 0)
                    ->where('status', 'active');
                if (!empty($input['stock_reservation_id'])) {
                    $reservationQuery->whereKey($input['stock_reservation_id']);
                }
                $reservations = $reservationQuery->lockForUpdate()->get();
                if ($reservations->count() !== 1) {
                    throw ValidationException::withMessages(['items' => 'Reservation harus dipilih secara eksplisit jika terdapat lebih dari satu dimensi stok aktif.']);
                }
                $reservation = $reservations->first();
                $dimension = DB::table('stock_dimensions')->where('id', $reservation->stock_dimension_id)->first();
                if ($product->tracking_type === 'serial') {
                    if (!$dimension || $dimension->serial_id === null || DecimalAmount::compareQuantities($input['qty'], '1.000000') !== 0) {
                        throw ValidationException::withMessages(['items' => 'Reservation serial harus menunjuk satu dimensi serial dengan kuantitas satu.']);
                    }
                    $serial = DB::table('serial_numbers')->where('id', $dimension->serial_id)->lockForUpdate()->first();
                    if (!$serial || (int) $serial->current_stock_dimension_id !== (int) $dimension->id) {
                        throw ValidationException::withMessages(['items' => 'Serial number tidak lagi berada pada dimensi stok reservation.']);
                    }
                } elseif ($dimension?->serial_id !== null) {
                    throw ValidationException::withMessages(['items' => 'Dimensi serial tidak cocok dengan kebijakan tracking produk.']);
                }

                $reservedOutstanding = DecimalAmount::subtractQuantities(
                    DecimalAmount::subtractQuantities((string) $reservation->qty_reserved, (string) $reservation->qty_fulfilled),
                    (string) $reservation->qty_released
                );
                $draftAllocated = DeliveryOrderItem::query()
                    ->where(function ($query) use ($reservation, $line): void {
                        if ($reservation) {
                            $query->where('stock_reservation_id', $reservation->id)
                                ->orWhere(function ($legacy) use ($line): void {
                                    $legacy->whereNull('stock_reservation_id')->where('sales_order_item_id', $line->id);
                                });
                        }
                    })
                    ->whereHas('deliveryOrder', fn ($query) => $query->where('warehouse_id', $warehouse->id)->where('status', 'draft'))
                    ->sum('qty');
                $availableForDelivery = DecimalAmount::subtractQuantities($reservedOutstanding, (string) $draftAllocated);

                if (DecimalAmount::compareQuantities($input['qty'], $availableForDelivery) > 0) {
                    throw ValidationException::withMessages(['items' => 'Kuantitas DO melebihi reservation aktif yang belum dialokasikan ke DO draft.']);
                }

                $prepared[] = ['line' => $line, 'product' => $product, 'quantity' => $input['qty'], 'reservation' => $reservation];
            }

            $header = DeliveryOrder::query()->create([
                'document_no' => 'DO-'.Str::uuid(),
                'branch_id' => $order->branch_id,
                'warehouse_id' => $warehouse->id,
                'sales_order_id' => $order->id,
                'customer_id' => $order->customer_id,
                'delivery_date' => $data['delivery_date'],
                'status' => 'draft',
                'created_by' => $request->user()->id,
            ]);

            foreach ($prepared as $index => $entry) {
                /** @var SalesOrderItem $line */
                $line = $entry['line'];
                DeliveryOrderItem::query()->create([
                    'delivery_order_id' => $header->id,
                    'line_no' => $index + 1,
                    'sales_order_item_id' => $line->id,
                    'stock_reservation_id' => $entry['reservation']->id,
                    'product_id' => $entry['product']->id,
                    'variant_id' => $line->variant_id,
                    'qty' => $entry['quantity'],
                    'unit_id' => $line->unit_id,
                ]);
            }

            return $header->load(['salesOrder:id,document_no', 'customer:id,code,name', 'warehouse:id,code,name', 'items.product:id,code,name']);
        }, 3);

        return $this->success(['delivery_order' => $deliveryOrder], 201);
    }

    public function post(Request $request, DeliveryOrder $deliveryOrder): JsonResponse
    {
        Gate::authorize('sales.delivery-orders.manage');
        abort_unless($request->user()->canAccessBranch((int) $deliveryOrder->branch_id), 403);
        abort_unless($request->user()->canAccessWarehouse((int) $deliveryOrder->warehouse_id), 403);

        $posted = DB::transaction(function () use ($deliveryOrder, $request): DeliveryOrder {
            $warehouse = Warehouse::query()->lockForUpdate()->findOrFail($deliveryOrder->warehouse_id);
            $document = DeliveryOrder::query()->whereKey($deliveryOrder->id)->lockForUpdate()->firstOrFail();

            if ($document->status !== 'draft') {
                throw ValidationException::withMessages(['delivery_order' => 'Hanya Delivery Order berstatus draft yang dapat diposting.']);
            }

            $order = SalesOrder::query()->whereKey($document->sales_order_id)->lockForUpdate()->firstOrFail();
            if (!$warehouse->is_active || (int) $warehouse->branch_id !== (int) $document->branch_id || !$warehouse->branch->is_active) {
                throw ValidationException::withMessages(['warehouse_id' => 'Gudang atau cabang tidak aktif atau tidak sesuai dengan Delivery Order.']);
            }

            $items = DeliveryOrderItem::query()->where('delivery_order_id', $document->id)->orderBy('line_no')->lockForUpdate()->get();
            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'Delivery Order tidak memiliki item.']);
            }

            foreach ($items as $item) {
                $line = SalesOrderItem::query()->whereKey($item->sales_order_item_id)
                    ->where('sales_order_id', $order->id)->lockForUpdate()->firstOrFail();
                $product = Product::query()->whereKey($item->product_id)->lockForUpdate()->firstOrFail();
                if (!$product->is_active || !$product->is_stock_item
                    || (int) $line->product_id !== (int) $product->id || (int) $line->variant_id !== (int) $item->variant_id) {
                    throw ValidationException::withMessages(['items' => 'Produk atau varian DO tidak lagi valid untuk posting.']);
                }

                $reservationQuery = StockReservation::query()
                    ->where('source_type', 'sales_order')
                    ->where('source_id', $order->id)
                    ->where('source_line_id', $line->id)
                    ->where('warehouse_id', $warehouse->id)
                    ->where('product_id', $item->product_id)
                    ->where('variant_key', $item->variant_id ?? 0)
                    ->where('status', 'active');
                if ($item->stock_reservation_id !== null) {
                    $reservationQuery->whereKey($item->stock_reservation_id);
                }
                $reservation = $reservationQuery->lockForUpdate()->first();

                if (!$reservation) {
                    throw ValidationException::withMessages(['items' => 'Reservation aktif tidak ditemukan saat posting DO.']);
                }

                $outstanding = DecimalAmount::subtractQuantities(
                    DecimalAmount::subtractQuantities((string) $reservation->qty_reserved, (string) $reservation->qty_fulfilled),
                    (string) $reservation->qty_released
                );
                if (DecimalAmount::compareQuantities((string) $item->qty, $outstanding) > 0) {
                    throw ValidationException::withMessages(['items' => 'Kuantitas DO melebihi reservation yang masih aktif.']);
                }

                $dimension = $reservation->dimension()->first();
                if ($product->tracking_type === 'serial') {
                    if (!$dimension || $dimension->serial_id === null || DecimalAmount::compareQuantities((string) $item->qty, '1.000000') !== 0) {
                        throw ValidationException::withMessages(['items' => 'Fulfillment serial wajib satu unit per dimensi serial.']);
                    }
                    $serial = DB::table('serial_numbers')->where('id', $dimension->serial_id)->lockForUpdate()->first();
                    if (!$serial || (int) $serial->current_stock_dimension_id !== (int) $dimension->id) {
                        throw ValidationException::withMessages(['items' => 'Serial number tidak lagi berada pada dimensi stok reservation.']);
                    }
                } elseif ($dimension?->serial_id !== null) {
                    throw ValidationException::withMessages(['items' => 'Dimensi serial tidak cocok dengan kebijakan tracking produk.']);
                }

                $balance = StockBalance::query()
                    ->where('stock_dimension_id', $reservation->stock_dimension_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (DecimalAmount::compareQuantities(
                        DecimalAmount::subtractQuantities(
                            DecimalAmount::subtractQuantities((string) $balance->on_hand, (string) $balance->qty_quarantine),
                            (string) $balance->qty_damaged,
                        ),
                        (string) $item->qty,
                    ) < 0 || DecimalAmount::compareQuantities((string) $balance->reserved_quantity, (string) $item->qty) < 0) {
                    throw ValidationException::withMessages(['items' => 'Saldo fisik atau reservation tidak mencukupi saat posting DO.']);
                }

                app(\App\Services\Inventory\StockOpnameFreezeService::class)->assertDimensionMovable((int) $balance->stock_dimension_id);

                $balance->reserved_quantity = DecimalAmount::subtractQuantities((string) $balance->reserved_quantity, (string) $item->qty);
                $balance->save();

                $reservation->qty_fulfilled = DecimalAmount::addQuantities((string) $reservation->qty_fulfilled, (string) $item->qty);
                $remaining = DecimalAmount::subtractQuantities($outstanding, (string) $item->qty);
                if (DecimalAmount::compareQuantities($remaining, '0') === 0) {
                    $reservation->status = DecimalAmount::compareQuantities((string) $reservation->qty_released, '0') > 0 ? 'released' : 'fulfilled';
                }
                $reservation->last_fulfilled_at = now();
                $reservation->save();
                if ($dimension?->serial_id !== null) {
                    DB::table('serial_numbers')->where('id', $dimension->serial_id)->update([
                        'current_stock_dimension_id' => null,
                        'updated_by' => $request->user()->id,
                        'updated_at' => now(),
                    ]);
                }

                $line->qty_reserved = DecimalAmount::subtractQuantities((string) $line->qty_reserved, (string) $item->qty);
                $line->qty_delivered = DecimalAmount::addQuantities((string) $line->qty_delivered, (string) $item->qty);
                $line->save();
                $valuationMethod = DB::table('products')->where('id', $item->product_id)->value('valuation_method') ?? 'fifo';
                $valuationService = app(\App\Services\Inventory\FifoCostLayerConsumptionService::class);
                $mwaService = app(\App\Services\Inventory\MwaValuationService::class);
                $costPlan = $valuationMethod === 'mwa'
                    ? $mwaService->planOutbound((int) $warehouse->id, (int) $item->product_id, (string) $item->qty)
                    : $valuationService->planForDelivery((int) $balance->stock_dimension_id, (string) $item->qty);
                $eventId = (string) Str::uuid();
                $occurredAt = now();
                $ledger = StockLedger::query()->create([
                    'event_id' => $eventId,
                    'transaction_uuid' => $eventId,
                    'branch_id' => $document->branch_id,
                    'stock_dimension_id' => $balance->stock_dimension_id,
                    'warehouse_id' => $warehouse->id,
                    'product_id' => $item->product_id,
                    'variant_id' => $item->variant_id,
                    'movement_type' => 'delivery_out',
                    'quantity_delta' => '-'.$item->qty,
                    'qty_in' => '0.000000',
                    'qty_out' => $item->qty,
                    'unit_cost' => $costPlan['unit_cost'] ?? null,
                    'total_cost' => $costPlan['total_cost'] ?? null,
                    'source_type' => 'delivery_order',
                    'source_id' => $document->id,
                    'source_line_id' => $line->id,
                    'source_reference' => $document->document_no,
                    'reason' => 'Pengiriman untuk Sales Order '.$order->document_no,
                    'created_by' => $request->user()->id,
                    'occurred_at' => $occurredAt,
                    'transaction_date' => $occurredAt,
                    'posted_at' => $occurredAt,
                ]);
                app(\App\Services\Inventory\StockConditionBalanceService::class)->decreaseOnHand(
                    (int) $balance->stock_dimension_id, (string) $item->qty, 'available',
                    'delivery_order', (int) $document->id, (int) $item->id, (int) $request->user()->id
                );
                if ($valuationMethod === 'mwa') {
                    $mwaService->recordOutbound($costPlan, $ledger, (int) $request->user()->id, 'delivery_order', (int) $document->id, (int) $line->id, 'delivery_out');
                } elseif ($costPlan !== null) {
                    $valuationService->recordDeliveryConsumption($costPlan, $ledger, (int) $request->user()->id, (int) $document->id, (int) $line->id);
                }
            }

            $document->update(['status' => 'posted', 'shipped_at' => now(), 'posted_at' => now()]);

            OutboxMessage::query()->create([
                'event_id' => (string) Str::uuid(),
                'event_type' => 'DeliveryOrderPosted',
                'aggregate_type' => 'delivery_order',
                'aggregate_id' => (string) $document->id,
                'payload' => [
                    'delivery_order_id' => $document->id,
                    'document_no' => $document->document_no,
                    'sales_order_id' => $order->id,
                    'branch_id' => $document->branch_id,
                    'warehouse_id' => $warehouse->id,
                ],
                'occurred_at' => now(),
                'available_at' => now(),
            ]);

            return $document->fresh(['salesOrder:id,document_no', 'warehouse:id,code,name', 'items.product:id,code,name']);
        }, 3);

        return $this->success(['delivery_order' => $posted]);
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
