<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\StockOpname;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class StockOpnameController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('inventory.stock.view');

        $data = $request->validate([
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'status' => ['nullable', 'string', 'max:32'],
            'count_mode' => ['nullable', 'in:full,cycle'],
            'search' => ['nullable', 'string', 'max:80'],
        ]);

        $query = StockOpname::query()
            ->with(['warehouse:id,branch_id,code,name', 'creator:id,name'])
            ->whereHas('warehouse', fn ($warehouse) => $warehouse->visibleTo($request->user()));

        if (!empty($data['warehouse_id'])) {
            $query->where('warehouse_id', $data['warehouse_id']);
        }
        if (!empty($data['status'])) {
            $query->where('status', $data['status']);
        }
        if (!empty($data['count_mode'])) {
            $query->where('count_mode', $data['count_mode']);
        }
        if (!empty($data['search'])) {
            $query->where('opname_no', 'like', '%'.$data['search'].'%');
        }

        return $this->success($query->latest('id')->paginate(50));
    }

    public function show(Request $request, StockOpname $stockOpname): JsonResponse
    {
        Gate::authorize('inventory.stock.view');

        abort_unless($request->user()->canAccessWarehouse((int) $stockOpname->warehouse_id), 403);

        return $this->success($stockOpname->load([
            'warehouse:id,branch_id,code,name',
            'creator:id,name',
            'approver:id,name',
            'poster:id,name',
            'closer:id,name',
            'items.dimension.product:id,code,name,base_unit_id,tracking_type',
            'items.dimension.variant:id,sku,variant_name',
            'items.dimension.location:id,warehouse_id,code,name',
            'items.dimension.batch:id,product_id,batch_no,expiry_date',
            'items.dimension.serial:id,product_id,serial_no,status',
            'items.counter:id,name',
            'items.recounter:id,name',
        ]));
    }
}
