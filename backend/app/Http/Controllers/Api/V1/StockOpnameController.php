<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\StockDimension;
use App\Models\StockOpname;
use App\Models\Warehouse;
use App\Services\DocumentNumberService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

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

        if (!empty($data['warehouse_id'])) $query->where('warehouse_id', $data['warehouse_id']);
        if (!empty($data['status'])) $query->where('status', $data['status']);
        if (!empty($data['count_mode'])) $query->where('count_mode', $data['count_mode']);
        if (!empty($data['search'])) $query->where('opname_no', 'like', '%'.$data['search'].'%');

        return $this->success($query->latest('id')->paginate(50));
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('inventory.stock.manage');

        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'count_mode' => ['required', 'in:full,cycle'],
            'dimension_ids' => ['required_if:count_mode,cycle', 'prohibited_if:count_mode,full', 'array', 'min:1', 'max:5000'],
            'dimension_ids.*' => ['required', 'integer', 'distinct', 'exists:stock_dimensions,id'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        abort_unless($request->user()->canAccessWarehouse((int) $data['warehouse_id']), 403);

        $opname = DB::transaction(function () use ($data, $request): StockOpname {
            $warehouse = Warehouse::query()->lockForUpdate()->findOrFail($data['warehouse_id']);
            if (!$warehouse->is_active || !$warehouse->branch?->is_active) {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'Gudang dan cabangnya harus aktif untuk membuat Stock Opname.',
                ]);
            }

            $dimensions = StockDimension::query()
                ->where('warehouse_id', $warehouse->id)
                ->whereHas('product', fn ($query) => $query->where('is_active', true)->where('is_stock_item', true));

            if ($data['count_mode'] === 'cycle') {
                $requestedIds = collect($data['dimension_ids'])->map(fn ($id) => (int) $id)->unique()->values();
                $validIds = (clone $dimensions)->whereIn('id', $requestedIds)->pluck('id');
                if ($validIds->count() !== $requestedIds->count()) {
                    throw ValidationException::withMessages([
                        'dimension_ids' => 'Seluruh stock dimension harus aktif, merupakan item stok, dan berada pada gudang yang dipilih.',
                    ]);
                }
            }

            try {
                $documentNo = app(DocumentNumberService::class)->next(
                    'stock_opname',
                    (int) $warehouse->branch_id,
                    Carbon::now()
                );
            } catch (\RuntimeException | \InvalidArgumentException $exception) {
                throw ValidationException::withMessages([
                    'document_sequence' => 'Sequence Stock Opname belum dikonfigurasi untuk cabang dan tahun buku aktif.',
                ]);
            }

            $header = StockOpname::query()->create([
                'opname_no' => $documentNo,
                'branch_id' => $warehouse->branch_id,
                'warehouse_id' => $warehouse->id,
                'count_mode' => $data['count_mode'],
                'status' => 'draft',
                'created_by' => $request->user()->id,
                'notes' => $data['notes'] ?? null,
            ]);

            $selectedDimensions = $data['count_mode'] === 'cycle'
                ? (clone $dimensions)->whereIn('id', $requestedIds)
                : $dimensions;

            $selectedDimensions->orderBy('id')->chunkById(500, function ($items) use ($header): void {
                $rows = $items->map(fn (StockDimension $dimension) => [
                    'stock_opname_id' => $header->id,
                    'stock_dimension_id' => $dimension->id,
                    'cutoff_on_hand' => 0,
                    'count_status' => 'pending',
                    'created_at' => now(),
                    'updated_at' => now(),
                ])->all();

                DB::table('stock_opname_items')->insert($rows);
            });

            if (!$header->items()->exists()) {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'Tidak ada stock dimension item yang memenuhi cakupan Stock Opname.',
                ]);
            }

            return $header->load(['warehouse:id,branch_id,code,name', 'creator:id,name', 'items']);
        }, 3);

        return $this->success(['stock_opname' => $opname], 201);
    }


    public function start(Request $request, StockOpname $stockOpname): JsonResponse
    {
        Gate::authorize('inventory.stock.manage');
        abort_unless($request->user()->canAccessWarehouse((int) $stockOpname->warehouse_id), 403);

        $started = DB::transaction(function () use ($stockOpname, $request): StockOpname {
            $opname = StockOpname::query()->lockForUpdate()->findOrFail($stockOpname->id);
            if ($opname->status !== 'draft') {
                throw ValidationException::withMessages([
                    'status' => 'Hanya Stock Opname berstatus draft yang dapat dimulai.',
                ]);
            }

            // This is the same serialization boundary used by inventory movement commands.
            $warehouse = Warehouse::query()->lockForUpdate()->findOrFail($opname->warehouse_id);
            if (!$warehouse->is_active || !$warehouse->branch?->is_active) {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'Gudang dan cabangnya harus aktif untuk memulai Stock Opname.',
                ]);
            }

            $cutoffAt = Carbon::now();
            $items = $opname->items()->orderBy('id')->get(['id', 'stock_dimension_id']);
            if ($items->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'Stock Opname tidak memiliki item untuk dihitung.',
                ]);
            }

            foreach ($items->chunk(500) as $chunk) {
                $dimensionIds = $chunk->pluck('stock_dimension_id')->map(fn ($id) => (int) $id)->all();
                $balances = DB::table('stock_balances')
                    ->where('warehouse_id', $warehouse->id)
                    ->whereIn('stock_dimension_id', $dimensionIds)
                    ->lockForUpdate()
                    ->get(['stock_dimension_id', 'on_hand'])
                    ->keyBy('stock_dimension_id');

                foreach ($chunk as $item) {
                    $balance = $balances->get($item->stock_dimension_id);
                    DB::table('stock_opname_items')->where('id', $item->id)->update([
                        'cutoff_on_hand' => $balance ? $balance->on_hand : '0.000000',
                        'count_status' => 'pending',
                        'updated_at' => $cutoffAt,
                    ]);
                }
            }

            $opname->forceFill([
                'status' => 'counting',
                'cutoff_at' => $cutoffAt,
                'started_at' => $cutoffAt,
            ])->save();

            return $opname->fresh()->load([
                'warehouse:id,branch_id,code,name',
                'items.dimension.product:id,code,name',
            ]);
        }, 3);

        return $this->success(['stock_opname' => $started]);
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
