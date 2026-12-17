<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\StockBalance;
use App\Models\StockDimension;
use App\Models\StockLedger;
use App\Models\StockOpname;
use App\Models\StockOpnameItem;
use App\Models\Warehouse;
use App\Services\Inventory\StockOpnameFreezeService;
use App\Support\DecimalAmount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StockOpnameController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('inventory.opname.view');
        $query = StockOpname::query()->with(['warehouse:id,branch_id,code,name', 'creator:id,name'])->withCount('items')
            ->whereHas('warehouse', fn ($q) => $q->visibleTo($request->user()));
        if ($request->filled('warehouse_id')) $query->where('warehouse_id', $request->integer('warehouse_id'));
        if ($request->filled('status')) $query->where('status', $request->string('status')->toString());
        return response()->json(['success' => true, 'data' => $query->latest('id')->paginate(25)]);
    }

    public function options(Request $request): JsonResponse
    {
        Gate::authorize('inventory.opname.view');
        $warehouses = Warehouse::query()->visibleTo($request->user())->where('is_active', true)->orderBy('name')->get(['id','branch_id','code','name']);
        $dimensions = collect();
        if ($request->filled('warehouse_id')) {
            $warehouse = Warehouse::query()->visibleTo($request->user())->findOrFail($request->integer('warehouse_id'));
            $dimensions = StockDimension::query()->where('warehouse_id', $warehouse->id)->with(['product:id,code,name','variant:id,sku,variant_name','location:id,code,name','batch:id,batch_no','serial:id,serial_no','balance:stock_dimension_id,on_hand'])->orderBy('product_id')->orderBy('id')->get();
        }
        return response()->json(['success' => true, 'data' => ['warehouses' => $warehouses, 'dimensions' => $dimensions]]);
    }

    public function show(Request $request, StockOpname $stockOpname): JsonResponse
    {
        Gate::authorize('inventory.opname.view');
        abort_unless($request->user()->canAccessWarehouse((int) $stockOpname->warehouse_id), 403);
        return response()->json(['success' => true, 'data' => $stockOpname->load(['warehouse:id,branch_id,code,name', 'creator:id,name', 'items.dimension.product:id,code,name,base_unit_id', 'items.dimension.variant:id,sku,variant_name', 'items.dimension.location:id,code,name', 'items.dimension.batch:id,batch_no,expiry_date', 'items.counter:id,name'])]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('inventory.opname.manage');
        $data = $request->validate(['warehouse_id' => ['required','integer','exists:warehouses,id'], 'stock_dimension_ids' => ['required','array','min:1'], 'stock_dimension_ids.*' => ['required','integer','distinct','exists:stock_dimensions,id'], 'count_date' => ['required','date'], 'notes' => ['nullable','string','max:2000']]);
        abort_unless($request->user()->canAccessWarehouse((int) $data['warehouse_id']), 403);
        $opname = DB::transaction(function () use ($request, $data): StockOpname {
            $warehouse = Warehouse::query()->lockForUpdate()->findOrFail($data['warehouse_id']);
            if (!$warehouse->is_active || !$warehouse->branch->is_active) throw ValidationException::withMessages(['warehouse_id' => 'Gudang dan cabang harus aktif.']);
            $dimensions = StockDimension::query()->where('warehouse_id', $warehouse->id)->whereIn('id', $data['stock_dimension_ids'])->with('balance')->orderBy('id')->lockForUpdate()->get();
            if ($dimensions->count() !== count(array_unique($data['stock_dimension_ids']))) throw ValidationException::withMessages(['stock_dimension_ids' => 'Semua dimensi harus berasal dari gudang yang dipilih dan dapat diakses.']);
            $activeDimensionIds = DB::table('stock_opname_items as i')->join('stock_opnames as o','o.id','=','i.opname_id')->whereIn('i.stock_dimension_id',$dimensions->pluck('id'))->whereIn('o.status',['counting','recount','submitted','approved'])->pluck('i.stock_dimension_id')->all();
            if ($activeDimensionIds !== []) throw ValidationException::withMessages(['warehouse_id' => 'Sebagian dimensi stok sudah berada dalam Stock Opname aktif.']);
            $opname = StockOpname::query()->create(['document_no' => 'SO-'.now()->format('Ymd').'-'.Str::upper(Str::random(8)), 'branch_id' => $warehouse->branch_id, 'warehouse_id' => $warehouse->id, 'count_date' => $data['count_date'], 'status' => 'counting', 'freeze_policy' => 'dimension', 'notes' => $data['notes'] ?? null, 'created_by' => $request->user()->id]);
            foreach ($dimensions as $dimension) {
                $opname->items()->create(['stock_dimension_id' => $dimension->id, 'system_qty' => $dimension->balance?->on_hand ?? '0.000000', 'recount_status' => 'pending']);
            }
            return $opname;
        }, 3);
        return response()->json(['success' => true, 'data' => $opname->load('items.dimension.product:id,code,name')], 201);
    }

    public function count(Request $request, StockOpname $stockOpname, StockOpnameItem $item): JsonResponse
    {
        Gate::authorize('inventory.opname.count');
        abort_unless((int) $item->opname_id === (int) $stockOpname->id, 404);
        abort_unless($request->user()->canAccessWarehouse((int) $stockOpname->warehouse_id), 403);
        $data = $request->validate(['counted_qty' => ['required','numeric','string','min:0','decimal:0,6'], 'notes' => ['nullable','string','max:1000'], 'positive_variance_unit_cost_base' => ['nullable','numeric','string','min:0','decimal:0,4'], 'positive_variance_source_reference' => ['required_if:positive_variance,1','nullable','string','min:3','max:100']]);
        $updated = DB::transaction(function () use ($request, $stockOpname, $item, $data): StockOpnameItem {
            $opname = StockOpname::query()->lockForUpdate()->findOrFail($stockOpname->id);
            if (!in_array($opname->status, ['counting','recount'], true)) throw ValidationException::withMessages(['status' => 'Opname tidak sedang dalam tahap penghitungan.']);
            $row = StockOpnameItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            $balance = StockBalance::query()->where('stock_dimension_id',$row->stock_dimension_id)->lockForUpdate()->first();
            $systemQty = (string) ($balance?->on_hand ?? '0.000000');
            $variance = $this->signedDifference((string) $data['counted_qty'], $systemQty);
            $positiveVariance = DecimalAmount::compareQuantities((string) $data['counted_qty'], $systemQty) > 0;
            if ($positiveVariance && (!isset($data['positive_variance_unit_cost_base']) || !isset($data['positive_variance_source_reference']))) throw ValidationException::withMessages(['positive_variance_unit_cost_base' => 'Selisih lebih Stock Opname wajib memiliki biaya per unit dan referensi dokumen sumber.']);
            $row->update(['system_qty' => $systemQty, 'counted_qty' => $data['counted_qty'], 'variance_qty' => $variance, 'positive_variance_unit_cost_base' => $positiveVariance ? $data['positive_variance_unit_cost_base'] : null, 'positive_variance_source_reference' => $positiveVariance ? $data['positive_variance_source_reference'] : null, 'recount_status' => 'counted', 'count_round' => $row->count_round + ($row->recount_status === 'recount_required' ? 1 : 0), 'count_notes' => $data['notes'] ?? null, 'counted_by' => $request->user()->id, 'counted_at' => now()]);
            $opname->update(['status' => 'counting']);
            return $row->fresh();
        }, 3);
        return response()->json(['success' => true, 'data' => $updated]);
    }

    public function requestRecount(Request $request, StockOpname $stockOpname, StockOpnameItem $item): JsonResponse
    {
        Gate::authorize('inventory.opname.approve');
        abort_unless((int) $item->opname_id === (int) $stockOpname->id, 404);
        abort_unless($request->user()->canAccessWarehouse((int) $stockOpname->warehouse_id), 403);
        $data = $request->validate(['reason' => ['required','string','min:3','max:500']]);
        $row = DB::transaction(function () use ($stockOpname, $item, $data): StockOpnameItem {
            $opname = StockOpname::query()->lockForUpdate()->findOrFail($stockOpname->id);
            if (!in_array($opname->status, ['counting','recount'], true)) throw ValidationException::withMessages(['status' => 'Recount hanya dapat diminta sebelum pengajuan.']);
            $row = StockOpnameItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            $row->update(['recount_status' => 'recount_required', 'count_notes' => $data['reason'], 'counted_qty' => null, 'variance_qty' => null, 'positive_variance_unit_cost_base' => null, 'positive_variance_source_reference' => null, 'counted_by' => null, 'counted_at' => null]);
            $opname->update(['status' => 'recount']);
            return $row->fresh();
        }, 3);
        return response()->json(['success' => true, 'data' => $row]);
    }

    public function submit(Request $request, StockOpname $stockOpname): JsonResponse
    {
        Gate::authorize('inventory.opname.manage');
        abort_unless($request->user()->canAccessWarehouse((int) $stockOpname->warehouse_id), 403);
        $opname = DB::transaction(function () use ($request, $stockOpname): StockOpname {
            $row = StockOpname::query()->lockForUpdate()->withCount(['items as pending_count' => fn ($q) => $q->where(function ($pending) { $pending->where('recount_status','!=','counted')->orWhereNull('counted_qty'); })])->findOrFail($stockOpname->id);
            if ($row->status !== 'counting' || $row->pending_count > 0) throw ValidationException::withMessages(['status' => 'Semua item harus dihitung dan recount harus selesai sebelum submit.']);
            $row->update(['status' => 'submitted', 'submitted_by' => $request->user()->id, 'submitted_at' => now()]);
            return $row->fresh();
        }, 3);
        return response()->json(['success' => true, 'data' => $opname]);
    }

    public function approve(Request $request, StockOpname $stockOpname): JsonResponse
    {
        Gate::authorize('inventory.opname.approve');
        abort_unless($request->user()->canAccessWarehouse((int) $stockOpname->warehouse_id), 403);
        $opname = DB::transaction(function () use ($request, $stockOpname): StockOpname {
            $row = StockOpname::query()->lockForUpdate()->with('items')->findOrFail($stockOpname->id);
            if ($row->status !== 'submitted' || $row->items->contains(fn ($item) => $item->recount_status !== 'counted' || $item->counted_qty === null)) throw ValidationException::withMessages(['status' => 'Opname belum siap disetujui.']);
            $row->update(['status' => 'approved', 'approved_by' => $request->user()->id, 'approved_at' => now()]);
            return $row->fresh();
        }, 3);
        return response()->json(['success' => true, 'data' => $opname]);
    }

    public function post(Request $request, StockOpname $stockOpname): JsonResponse
    {
        Gate::authorize('inventory.opname.post');
        abort_unless($request->user()->canAccessWarehouse((int) $stockOpname->warehouse_id), 403);
        $opname = DB::transaction(function () use ($request, $stockOpname): StockOpname {
            $row = StockOpname::query()->lockForUpdate()->with('items')->findOrFail($stockOpname->id);
            if ($row->status !== 'approved') throw ValidationException::withMessages(['status' => 'Hanya opname yang disetujui dapat diposting.']);
            $warehouse = Warehouse::query()->lockForUpdate()->findOrFail($row->warehouse_id);
            foreach ($row->items->sortBy('stock_dimension_id') as $item) {
                $dimension = StockDimension::query()->whereKey($item->stock_dimension_id)->lockForUpdate()->firstOrFail();
                $balance = StockBalance::query()->where('stock_dimension_id',$dimension->id)->lockForUpdate()->first();
                if (!$balance) $balance = StockBalance::query()->create(['stock_dimension_id'=>$dimension->id,'warehouse_id'=>$warehouse->id,'product_id'=>$dimension->product_id,'variant_id'=>$dimension->variant_id,'variant_key'=>$dimension->variant_id ?? 0,'on_hand'=>'0.000000']);
                $current = (string) $balance->on_hand;
                $variance = $this->signedDifference((string) $item->counted_qty, $current);
                if (DecimalAmount::compareQuantities((string) $item->counted_qty, DecimalAmount::addQuantities(DecimalAmount::addQuantities((string) $balance->reserved_quantity,(string) $balance->qty_quarantine),(string) $balance->qty_damaged)) < 0) throw ValidationException::withMessages(['items' => 'Hasil hitung tidak boleh lebih kecil dari reservation, quarantine, dan damaged stock.']);
                if ($varianceDirection = DecimalAmount::compareQuantities((string) $item->counted_qty, $current)) {
                    $varianceMagnitude = $varianceDirection > 0 ? $variance : ltrim($variance, '-');
                    $valuationMethod = $dimension->product->valuation_method ?? 'fifo';
                    $valuationService = app(\App\Services\Inventory\FifoCostLayerConsumptionService::class);
                    $mwaService = app(\App\Services\Inventory\MwaValuationService::class);
                    $valuationPlan = $varianceDirection < 0
                        ? ($valuationMethod === 'mwa'
                            ? $mwaService->planOutbound((int) $warehouse->id, (int) $dimension->product_id, $varianceMagnitude)
                            : $valuationService->planForOutbound((int) $dimension->id, $varianceMagnitude))
                        : null;
                    if ($varianceDirection > 0 && (!isset($item->positive_variance_unit_cost_base) || !isset($item->positive_variance_source_reference))) {
                        throw ValidationException::withMessages(['items' => 'Selisih lebih pada '.$row->document_no.' memerlukan biaya dan referensi sumber yang tervalidasi. Hitung ulang item sebelum pengajuan.']);
                    }
                    $inboundUnitCost = $varianceDirection > 0 ? rtrim(rtrim((string) $item->positive_variance_unit_cost_base, '0'), '.') : null;
                    $inboundTotalCost = $inboundUnitCost !== null ? DecimalAmount::lineTotal($varianceMagnitude, $inboundUnitCost) : null;
                    $eventId = (string) Str::uuid(); $in = $varianceDirection > 0 ? $varianceMagnitude : '0.000000'; $out = $varianceDirection < 0 ? $varianceMagnitude : '0.000000';
                    $ledger = StockLedger::query()->create(['event_id'=>$eventId,'transaction_uuid'=>$eventId,'branch_id'=>$row->branch_id,'stock_dimension_id'=>$dimension->id,'warehouse_id'=>$warehouse->id,'product_id'=>$dimension->product_id,'variant_id'=>$dimension->variant_id,'movement_type'=>'stock_opname_adjustment','quantity_delta'=>$variance,'qty_in'=>$in,'qty_out'=>$out,'unit_cost'=>$valuationPlan['unit_cost'] ?? $inboundUnitCost,'total_cost'=>$valuationPlan['total_cost'] ?? $inboundTotalCost,'source_type'=>'stock_opname','source_id'=>$row->id,'source_line_id'=>$item->id,'source_reference'=>$varianceDirection > 0 ? $item->positive_variance_source_reference : $row->document_no,'reason'=>'Penyesuaian hasil Stock Opname '.$row->document_no,'created_by'=>$request->user()->id,'occurred_at'=>$row->count_date->copy()->endOfDay(),'transaction_date'=>$row->count_date->copy()->endOfDay(),'posted_at'=>now()]);
                    $conditionService = app(\App\Services\Inventory\StockConditionBalanceService::class);
                    if ($varianceDirection > 0) {
                        $conditionService->increaseOnHand((int) $dimension->id, $varianceMagnitude, 'available', 'stock_opname', (int) $row->id, (int) $item->id, (int) $request->user()->id);
                    } else {
                        $conditionService->decreaseOnHand((int) $dimension->id, $varianceMagnitude, 'available', 'stock_opname', (int) $row->id, (int) $item->id, (int) $request->user()->id, [], true);
                    }
                    if ($varianceDirection > 0 && $valuationMethod === 'mwa') {
                        $mwaService->receive((int) $warehouse->id, (int) $dimension->product_id, $varianceMagnitude, $inboundTotalCost, (int) $request->user()->id, 'stock_opname', (int) $row->id, (int) $item->id, ledger: $ledger, movementType: 'stock_opname_in');
                    } elseif ($varianceDirection > 0) {
                        $layer = \App\Models\InventoryCostLayer::query()->create([
                            'receipt_cost_resolution_id' => null, 'goods_receipt_item_id' => null,
                            'stock_dimension_id' => $dimension->id, 'product_id' => $dimension->product_id,
                            'branch_id' => $row->branch_id, 'warehouse_id' => $warehouse->id,
                            'layer_date' => $row->count_date->copy()->endOfDay(), 'received_quantity' => $varianceMagnitude,
                            'remaining_quantity' => $varianceMagnitude, 'unit_cost_base' => $inboundUnitCost,
                            'original_total_cost_base' => $inboundTotalCost, 'status' => 'open',
                        ]);
                        \App\Models\InventoryCostLayerMovement::query()->create([
                            'event_id' => (string) Str::uuid(), 'cost_layer_id' => $layer->id, 'stock_ledger_id' => $ledger->id,
                            'movement_type' => 'stock_opname_in', 'quantity_in' => $varianceMagnitude, 'quantity_out' => '0.000000',
                            'unit_cost_base' => $inboundUnitCost, 'total_cost_base' => $inboundTotalCost,
                            'source_type' => 'stock_opname', 'source_id' => $row->id, 'source_line_id' => $item->id,
                            'created_by' => $request->user()->id, 'occurred_at' => $row->count_date->copy()->endOfDay(),
                        ]);
                    } elseif ($valuationPlan !== null && $valuationMethod === 'mwa') {
                        $mwaService->recordOutbound($valuationPlan, $ledger, (int) $request->user()->id, 'stock_opname', (int) $row->id, (int) $item->id, 'stock_opname_out');
                    } elseif ($valuationPlan !== null) {
                        $valuationService->recordOutboundConsumption($valuationPlan, $ledger, (int) $request->user()->id, 'stock_opname', (int) $row->id, (int) $item->id, 'stock_opname_out');
                    }
                }
                $item->update(['system_qty'=>$current,'variance_qty'=>$variance]);
            }
            $row->update(['status'=>'posted','posted_at'=>now()]);
            return $row->fresh();
        }, 3);
        return response()->json(['success' => true, 'data' => $opname->load('items')]);
    }

    private function signedDifference(string $left, string $right): string
    {
        $comparison = DecimalAmount::compareQuantities($left, $right);
        if ($comparison === 0) return '0.000000';
        return $comparison > 0
            ? DecimalAmount::subtractQuantities($left, $right)
            : '-'.DecimalAmount::subtractQuantities($right, $left);
    }

    public function cancel(Request $request, StockOpname $stockOpname): JsonResponse
    {
        Gate::authorize('inventory.opname.manage');
        abort_unless($request->user()->canAccessWarehouse((int) $stockOpname->warehouse_id), 403);
        $row = DB::transaction(function () use ($stockOpname): StockOpname {
            $opname = StockOpname::query()->lockForUpdate()->findOrFail($stockOpname->id);
            if (!in_array($opname->status,['counting','recount','submitted'],true)) throw ValidationException::withMessages(['status'=>'Opname pada status ini tidak dapat dibatalkan.']);
            $opname->update(['status'=>'cancelled']); return $opname->fresh();
        }, 3);
        return response()->json(['success'=>true,'data'=>$row]);
    }
}
