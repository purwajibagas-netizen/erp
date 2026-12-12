<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\Product;
use App\Models\SerialNumber;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class InventoryTrackingController extends Controller
{
    public function batches(Request $request): JsonResponse
    {
        Gate::authorize('inventory.stock.view');
        $data = $request->validate([
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            'status' => ['nullable', 'string', 'max:30'],
            'q' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $rows = Batch::query()
            ->with(['product:id,code,name', 'supplier:id,code,name'])
            ->when($data['product_id'] ?? null, fn ($query, $id) => $query->where('product_id', $id))
            ->when($data['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($data['q'] ?? null, fn ($query, $q) => $query->where('batch_no', 'like', '%'.$q.'%'))
            ->orderByDesc('id')
            ->paginate((int) ($data['per_page'] ?? 50));

        return $this->success($rows);
    }

    public function storeBatch(Request $request): JsonResponse
    {
        Gate::authorize('inventory.stock.manage');
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'batch_no' => ['required', 'string', 'max:190'],
            'manufacture_date' => ['nullable', 'date'],
            'expiry_date' => ['nullable', 'date', 'after_or_equal:manufacture_date'],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
        ]);

        $batch = DB::transaction(function () use ($data, $request): Batch {
            $product = Product::query()->lockForUpdate()->findOrFail($data['product_id']);
            abort_unless(in_array($product->tracking_type, ['batch', 'serial'], true), 422, 'Batch hanya dapat dibuat untuk produk dengan pelacakan batch atau serial.');
            $duplicate = Batch::query()->where('product_id', $product->id)->where('batch_no', $data['batch_no'])->exists();
            if ($duplicate) {
                throw ValidationException::withMessages(['batch_no' => 'Nomor batch sudah digunakan untuk produk ini.']);
            }

            $config = $product->batchConfig;
            if ($product->tracking_type === 'batch' && $config?->expiry_required && empty($data['expiry_date'])) {
                throw ValidationException::withMessages(['expiry_date' => 'Tanggal kedaluwarsa wajib diisi sesuai konfigurasi produk.']);
            }

            return Batch::query()->create([
                ...$data,
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);
        });

        return $this->success(['batch' => $batch->load(['product:id,code,name', 'supplier:id,code,name'])], 201);
    }

    public function serialNumbers(Request $request): JsonResponse
    {
        Gate::authorize('inventory.stock.view');
        $data = $request->validate([
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            'batch_id' => ['nullable', 'integer', 'exists:batches,id'],
            'status' => ['nullable', 'string', 'max:30'],
            'q' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'available_for_receipt' => ['nullable', 'boolean'],
            'available_for_reservation' => ['nullable', 'boolean'],
        ]);

        $rows = SerialNumber::query()
            ->with(['product:id,code,name', 'batch:id,product_id,batch_no,expiry_date', 'currentDimension:id,warehouse_id,location_id'])
            ->when($data['product_id'] ?? null, fn ($query, $id) => $query->where('product_id', $id))
            ->when($data['batch_id'] ?? null, fn ($query, $id) => $query->where('batch_id', $id))
            ->when($data['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($data['q'] ?? null, fn ($query, $q) => $query->where('serial_no', 'like', '%'.$q.'%'))
            ->when(($data['available_for_receipt'] ?? false) === true, function ($query): void {
                $query->whereNull('current_stock_dimension_id')
                    ->whereNotExists(function ($sub): void {
                        $sub->selectRaw('1')
                            ->from('stock_ledger')
                            ->join('stock_dimensions', 'stock_dimensions.id', '=', 'stock_ledger.stock_dimension_id')
                            ->whereColumn('stock_dimensions.serial_id', 'serial_numbers.id')
                            ->whereIn('stock_ledger.movement_type', ['delivery_out', 'transfer_dispatch']);
                    });
            })
            ->when(($data['available_for_reservation'] ?? false) === true, function ($query): void {
                $query->whereNotNull('current_stock_dimension_id')
                    ->whereExists(function ($sub): void {
                        $sub->selectRaw('1')
                            ->from('stock_balances')
                            ->whereColumn('stock_balances.stock_dimension_id', 'serial_numbers.current_stock_dimension_id')
                            ->whereRaw('stock_balances.on_hand - stock_balances.qty_quarantine - stock_balances.qty_damaged > stock_balances.reserved_quantity');
                    });
            })
            ->orderByDesc('id')
            ->paginate((int) ($data['per_page'] ?? 50));

        return $this->success($rows);
    }

    public function storeSerialNumber(Request $request): JsonResponse
    {
        Gate::authorize('inventory.stock.manage');
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'serial_no' => ['required', 'string', 'max:100'],
            'batch_id' => ['nullable', 'integer', 'exists:batches,id'],
        ]);

        $serial = DB::transaction(function () use ($data, $request): SerialNumber {
            $product = Product::query()->lockForUpdate()->findOrFail($data['product_id']);
            abort_unless($product->tracking_type === 'serial', 422, 'Serial number hanya dapat dibuat untuk produk dengan pelacakan serial.');
            $duplicate = SerialNumber::query()->where('product_id', $product->id)->where('serial_no', $data['serial_no'])->exists();
            if ($duplicate) {
                throw ValidationException::withMessages(['serial_no' => 'Serial number sudah digunakan untuk produk ini.']);
            }
            if (!empty($data['batch_id']) && !Batch::query()
                ->whereKey($data['batch_id'])->where('product_id', $product->id)->exists()) {
                throw ValidationException::withMessages(['batch_id' => 'Batch tidak aktif atau bukan milik produk yang dipilih.']);
            }

            return SerialNumber::query()->create([
                ...$data,
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);
        });

        return $this->success(['serial_number' => $serial->load(['product:id,code,name', 'batch:id,product_id,batch_no,expiry_date'])], 201);
    }

    public function locations(Request $request): JsonResponse
    {
        Gate::authorize('inventory.stock.view');
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'is_active' => ['nullable', 'boolean'],
            'q' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $warehouse = Warehouse::query()->findOrFail($data['warehouse_id']);
        abort_unless($request->user()->canAccessWarehouse((int) $warehouse->id), 403);

        $rows = WarehouseLocation::query()
            ->where('warehouse_id', $warehouse->id)
            ->when(array_key_exists('is_active', $data), fn ($query) => $query->where('is_active', $data['is_active']))
            ->when($data['q'] ?? null, fn ($query, $q) => $query->where(fn ($sub) => $sub->where('code', 'like', '%'.$q.'%')->orWhere('name', 'like', '%'.$q.'%')))
            ->orderBy('code')
            ->paginate((int) ($data['per_page'] ?? 50));

        return $this->success($rows);
    }

    public function storeLocation(Request $request): JsonResponse
    {
        Gate::authorize('inventory.stock.manage');
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'code' => ['required', 'string', 'max:64'],
            'name' => ['required', 'string', 'max:150'],
            'location_type' => ['nullable', 'string', 'max:32'],
        ]);

        $location = DB::transaction(function () use ($data, $request): WarehouseLocation {
            $warehouse = Warehouse::query()->lockForUpdate()->findOrFail($data['warehouse_id']);
            abort_unless($request->user()->canAccessWarehouse((int) $warehouse->id), 403);
            $duplicate = WarehouseLocation::query()->where('warehouse_id', $warehouse->id)->where('code', $data['code'])->exists();
            if ($duplicate) {
                throw ValidationException::withMessages(['code' => 'Kode lokasi sudah digunakan pada gudang ini.']);
            }

            return WarehouseLocation::query()->create([
                ...$data,
                'location_type' => $data['location_type'] ?? 'storage',
                'is_active' => true,
            ]);
        });

        return $this->success(['location' => $location->load('warehouse:id,branch_id,code,name')], 201);
    }

    private function success(mixed $data, int $status = 200): JsonResponse
    {
        $meta = ['timestamp' => now()->toISOString()];
        if ($data instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator) {
            $meta['pagination'] = [
                'current_page' => $data->currentPage(),
                'per_page' => $data->perPage(),
                'last_page' => $data->lastPage(),
                'total' => $data->total(),
            ];
            $data = $data->items();
        }

        return response()->json(['success' => true, 'data' => $data, 'meta' => $meta], $status);
    }
}
