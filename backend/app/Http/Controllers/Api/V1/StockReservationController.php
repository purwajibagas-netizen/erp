<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SalesOrder;
use App\Models\StockReservation;
use App\Services\Inventory\StockReservationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class StockReservationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('inventory.stock.view');
        $query = StockReservation::query()
            ->with(['warehouse:id,branch_id,code,name', 'product:id,code,name', 'variant:id,sku,variant_name', 'dimension.batch:id,product_id,batch_no,expiry_date', 'dimension.serial:id,product_id,serial_no', 'dimension.location:id,warehouse_id,code,name'])
            ->whereHas('warehouse', fn ($warehouse) => $warehouse->visibleTo($request->user()));

        if ($request->filled('sales_order_id')) {
            $query->where('source_type', 'sales_order')
                ->where('source_id', $request->integer('sales_order_id'));
        }
        if ($request->filled('warehouse_id')) {
            $query->where('warehouse_id', $request->integer('warehouse_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        $reservations = $query->latest('id')->paginate(50);

        return response()->json([
            'success' => true,
            'data' => $reservations->items(),
            'meta' => [
                'pagination' => [
                    'current_page' => $reservations->currentPage(),
                    'per_page' => $reservations->perPage(),
                    'last_page' => $reservations->lastPage(),
                    'total' => $reservations->total(),
                ],
                'timestamp' => now()->toISOString(),
            ],
        ]);
    }

    public function store(Request $request, StockReservationService $service): JsonResponse
    {
        Gate::authorize('inventory.stock.reserve');
        $data = $request->validate([
            'sales_order_id' => ['required', 'integer', 'exists:sales_orders,id'],
            'sales_order_item_id' => ['required', 'integer', 'exists:sales_order_items,id'],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'quantity' => ['required', 'string', 'numeric', 'gt:0', 'decimal:0,6'],
            'batch_id' => ['nullable', 'integer', 'exists:batches,id'],
            'serial_id' => ['nullable', 'integer', 'exists:serial_numbers,id'],
            'location_id' => ['nullable', 'integer', 'exists:warehouse_locations,id'],
        ]);

        $order = SalesOrder::query()->findOrFail($data['sales_order_id']);
        abort_unless($request->user()->canAccessBranch((int) $order->branch_id), 403);
        abort_unless($request->user()->canAccessWarehouse((int) $data['warehouse_id']), 403);

        $reservation = $service->reserveSalesOrderLine(
            (int) $data['sales_order_id'],
            (int) $data['sales_order_item_id'],
            (int) $data['warehouse_id'],
            $data['quantity'],
            (int) $request->user()->id,
            isset($data['batch_id']) ? (int) $data['batch_id'] : null,
            isset($data['serial_id']) ? (int) $data['serial_id'] : null,
            isset($data['location_id']) ? (int) $data['location_id'] : null,
        );

        return response()->json([
            'success' => true,
            'data' => ['reservation' => $reservation],
            'meta' => ['timestamp' => now()->toISOString()],
        ], 201);
    }


    public function reserveSalesOrder(Request $request, SalesOrder $salesOrder, StockReservationService $service): JsonResponse
    {
        Gate::authorize('inventory.stock.reserve');
        abort_unless($request->user()->canAccessBranch((int) $salesOrder->branch_id), 403);

        $data = $request->validate([
            'sales_order_item_id' => ['required', 'integer', 'exists:sales_order_items,id'],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'quantity' => ['required', 'string', 'numeric', 'gt:0', 'decimal:0,6'],
            'batch_id' => ['nullable', 'integer', 'exists:batches,id'],
            'serial_id' => ['nullable', 'integer', 'exists:serial_numbers,id'],
            'location_id' => ['nullable', 'integer', 'exists:warehouse_locations,id'],
        ]);
        abort_unless($request->user()->canAccessWarehouse((int) $data['warehouse_id']), 403);

        $reservation = $service->reserveSalesOrderLine(
            (int) $salesOrder->id,
            (int) $data['sales_order_item_id'],
            (int) $data['warehouse_id'],
            $data['quantity'],
            (int) $request->user()->id,
            isset($data['batch_id']) ? (int) $data['batch_id'] : null,
            isset($data['serial_id']) ? (int) $data['serial_id'] : null,
        );

        return response()->json([
            'success' => true,
            'data' => ['reservation' => $reservation],
            'meta' => ['timestamp' => now()->toISOString()],
        ], 201);
    }

    public function release(Request $request, StockReservation $reservation, StockReservationService $service): JsonResponse
    {
        Gate::authorize('inventory.stock.reserve');
        abort_unless($request->user()->canAccessBranch((int) $reservation->branch_id), 403);
        abort_unless($request->user()->canAccessWarehouse((int) $reservation->warehouse_id), 403);

        $data = $request->validate([
            'quantity' => ['sometimes', 'required', 'string', 'numeric', 'gt:0', 'decimal:0,6'],
        ]);

        $released = $service->release(
            (int) $reservation->id,
            $data['quantity'] ?? null,
            (int) $request->user()->id,
        );

        return response()->json([
            'success' => true,
            'data' => ['reservation' => $released],
            'meta' => ['timestamp' => now()->toISOString()],
        ]);
    }
}
