<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockDimension;
use App\Models\StockDisposal;
use App\Models\StockDisposalEvent;
use App\Models\StockDisposalItem;
use App\Models\StockLedger;
use App\Models\Warehouse;
use App\Services\Inventory\FifoCostLayerConsumptionService;
use App\Services\Inventory\MwaValuationService;
use App\Services\Inventory\StockOpnameFreezeService;
use App\Support\DecimalAmount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StockDisposalController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('inventory.disposals.view');
        $query = StockDisposal::query()->with(['warehouse:id,branch_id,code,name','requester:id,name','approver:id,name'])
            ->withCount('items')->whereHas('warehouse', fn ($q) => $q->visibleTo($request->user()));
        if ($request->filled('warehouse_id')) $query->where('warehouse_id',$request->integer('warehouse_id'));
        if ($request->filled('status')) $query->where('status',$request->string('status')->toString());
        return response()->json(['success'=>true,'data'=>$query->latest('id')->paginate(25)]);
    }

    public function options(Request $request): JsonResponse
    {
        Gate::authorize('inventory.disposals.view');
        $warehouses = Warehouse::query()->visibleTo($request->user())->where('is_active',true)->orderBy('name')->get(['id','branch_id','code','name']);
        $dimensions = collect();
        if ($request->filled('warehouse_id')) {
            $warehouse = Warehouse::query()->visibleTo($request->user())->findOrFail($request->integer('warehouse_id'));
            $dimensions = StockDimension::query()->where('warehouse_id',$warehouse->id)
                ->with(['product:id,code,name,tracking_type,valuation_method','variant:id,sku,variant_name','location:id,code,name','batch:id,batch_no','balance:stock_dimension_id,on_hand,qty_damaged'])
                ->whereHas('balance',fn($q)=>$q->where('qty_damaged','>',0))->orderBy('product_id')->orderBy('id')->get();
        }
        return response()->json(['success'=>true,'data'=>['warehouses'=>$warehouses,'dimensions'=>$dimensions]]);
    }

    public function show(Request $request, StockDisposal $stockDisposal): JsonResponse
    {
        Gate::authorize('inventory.disposals.view');
        abort_unless($request->user()->canAccessWarehouse((int)$stockDisposal->warehouse_id),403);
        return response()->json(['success'=>true,'data'=>$stockDisposal->load([
            'warehouse:id,branch_id,code,name','requester:id,name','approver:id,name',
            'items.dimension.product:id,code,name,tracking_type,valuation_method','items.dimension.variant:id,sku,variant_name',
            'items.dimension.location:id,code,name','items.dimension.batch:id,batch_no','items.inspector:id,name','events'
        ])]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('inventory.disposals.manage');
        $data=$request->validate([
            'warehouse_id'=>['required','integer','exists:warehouses,id'],'disposal_date'=>['required','date'],
            'notes'=>['nullable','string','max:2000'],'items'=>['required','array','min:1'],
            'items.*.stock_dimension_id'=>['required','integer','distinct','exists:stock_dimensions,id'],
            'items.*.quantity'=>['required','numeric','string','gt:0','decimal:0,6'],
            'items.*.reason'=>['required','string','min:3','max:1000'],
            'items.*.evidence'=>['required','array','min:1'],
        ]);
        abort_unless($request->user()->canAccessWarehouse((int)$data['warehouse_id']),403);
        $row=DB::transaction(function()use($request,$data):StockDisposal{
            $warehouse=Warehouse::query()->lockForUpdate()->findOrFail($data['warehouse_id']);
            if(!$warehouse->is_active||!$warehouse->branch->is_active)throw ValidationException::withMessages(['warehouse_id'=>'Gudang dan cabang harus aktif.']);
            $ids=collect($data['items'])->pluck('stock_dimension_id')->map(fn($id)=>(int)$id)->all();
            $dimensions=StockDimension::query()->where('warehouse_id',$warehouse->id)->whereIn('id',$ids)->with('product')->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if($dimensions->count()!==count($ids))throw ValidationException::withMessages(['items'=>'Semua dimensi harus berasal dari gudang terpilih.']);
            foreach($data['items'] as $line){
                $dimension=$dimensions->get((int)$line['stock_dimension_id']);
                if(!$dimension->product->is_active||!$dimension->product->is_stock_item)throw ValidationException::withMessages(['items'=>'Hanya produk stok aktif yang dapat didisposal.']);
                if($dimension->product->tracking_type==='serial'||$dimension->serial_id!==null)throw ValidationException::withMessages(['items'=>'Disposal produk serial ditahan sampai provenance biaya per serial tersedia.']);
                app(StockOpnameFreezeService::class)->assertDimensionMovable((int)$dimension->id);
                $balance=StockBalance::query()->where('stock_dimension_id',$dimension->id)->lockForUpdate()->first();
                if(!$balance)throw ValidationException::withMessages(['items'=>'Saldo damaged tidak tersedia pada dimensi yang dipilih.']);
                $reserved=(string)StockDisposalItem::query()->where('stock_dimension_id',$dimension->id)->whereHas('disposal',fn($q)=>$q->whereIn('status',['draft','submitted','approved']))->sum('disposal_quantity');
                if(DecimalAmount::compareQuantities(DecimalAmount::addQuantities($reserved,(string)$line['quantity']),(string)$balance->qty_damaged)>0)
                    throw ValidationException::withMessages(['items'=>'Kuantitas melebihi damaged stock yang belum dicadangkan.']);
            }
            $row=StockDisposal::query()->create([
                'document_no'=>'SD-'.now()->format('Ymd').'-'.Str::upper(Str::random(8)),
                'branch_id'=>$warehouse->branch_id,'warehouse_id'=>$warehouse->id,'disposal_date'=>$data['disposal_date'],
                'status'=>'draft','notes'=>$data['notes']??null,'requested_by'=>$request->user()->id,
            ]);
            foreach($data['items'] as $line){
                $dimension=$dimensions->get((int)$line['stock_dimension_id']);
                $balance=StockBalance::query()->where('stock_dimension_id',$dimension->id)->firstOrFail();
                $item=$row->items()->create([
                    'stock_dimension_id'=>$dimension->id,'disposal_quantity'=>$line['quantity'],
                    'damaged_quantity_snapshot'=>$balance->qty_damaged,'reason'=>$line['reason'],'evidence'=>$line['evidence'],
                ]);
                $this->event($row,'line_created',(int)$request->user()->id,['quantity'=>$line['quantity']],$item);
            }
            $this->event($row,'created',(int)$request->user()->id);
            return $row->load('items');
        },3);
        return response()->json(['success'=>true,'data'=>$row],201);
    }

    public function inspect(Request $request, StockDisposal $stockDisposal, StockDisposalItem $item): JsonResponse
    {
        abort_unless($request->user()->hasPermission('inventory.disposals.inspect'),403);
        abort_unless((int)$item->stock_disposal_id===(int)$stockDisposal->id,404);
        abort_unless($request->user()->canAccessWarehouse((int)$stockDisposal->warehouse_id),403);
        $data=$request->validate(['outcome'=>['required','in:damaged_scrap'],'notes'=>['required','string','min:3','max:1000'],'evidence'=>['required','array','min:1']]);
        $updated=DB::transaction(function()use($request,$stockDisposal,$item,$data):StockDisposalItem{
            $row=StockDisposal::query()->lockForUpdate()->findOrFail($stockDisposal->id);
            if($row->status!=='draft')throw ValidationException::withMessages(['status'=>'Inspeksi hanya dapat dilakukan pada draft.']);
            if((int)$row->requested_by===(int)$request->user()->id)throw ValidationException::withMessages(['inspector'=>'Inspector harus berbeda dari requester.']);
            $line=StockDisposalItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            $line->update(['inspected_by'=>$request->user()->id,'inspected_at'=>now(),'inspection_outcome'=>$data['outcome'],'inspection_notes'=>$data['notes'],'inspection_evidence'=>$data['evidence']]);
            $this->event($row,'inspected',(int)$request->user()->id,['outcome'=>$data['outcome']],$line);
            return $line->fresh();
        },3);
        return response()->json(['success'=>true,'data'=>$updated]);
    }

    public function submit(Request $request, StockDisposal $stockDisposal): JsonResponse
    {
        Gate::authorize('inventory.disposals.manage');
        abort_unless($request->user()->canAccessWarehouse((int)$stockDisposal->warehouse_id),403);
        $row=DB::transaction(function()use($request,$stockDisposal):StockDisposal{
            $doc=StockDisposal::query()->lockForUpdate()->with('items')->findOrFail($stockDisposal->id);
            if($doc->status!=='draft'||$doc->items->isEmpty()||$doc->items->contains(fn($i)=>!$i->inspected_by||$i->inspection_outcome!=='damaged_scrap'))
                throw ValidationException::withMessages(['status'=>'Semua baris harus selesai inspeksi sebelum submit.']);
            if((int)$doc->requested_by!==(int)$request->user()->id)throw ValidationException::withMessages(['requester'=>'Hanya requester yang dapat submit dokumen ini.']);
            $doc->update(['status'=>'submitted','submitted_by'=>$request->user()->id,'submitted_at'=>now()]);
            $this->event($doc,'submitted',(int)$request->user()->id);
            return $doc->fresh('items');
        },3);
        return response()->json(['success'=>true,'data'=>$row]);
    }

    public function approve(Request $request, StockDisposal $stockDisposal): JsonResponse
    {
        Gate::authorize('inventory.disposals.approve');
        abort_unless($request->user()->canAccessWarehouse((int)$stockDisposal->warehouse_id),403);
        $row=DB::transaction(function()use($request,$stockDisposal):StockDisposal{
            $doc=StockDisposal::query()->lockForUpdate()->with('items')->findOrFail($stockDisposal->id);
            if($doc->status!=='submitted')throw ValidationException::withMessages(['status'=>'Hanya dokumen submitted yang dapat disetujui.']);
            if((int)$doc->requested_by===(int)$request->user()->id||$doc->items->contains(fn($i)=>(int)$i->inspected_by===(int)$request->user()->id))
                throw ValidationException::withMessages(['approver'=>'Approver harus berbeda dari requester dan seluruh inspector.']);
            $doc->update(['status'=>'approved','approved_by'=>$request->user()->id,'approved_at'=>now()]);
            $this->event($doc,'approved',(int)$request->user()->id);
            return $doc->fresh('items');
        },3);
        return response()->json(['success'=>true,'data'=>$row]);
    }

    public function post(Request $request, StockDisposal $stockDisposal): JsonResponse
    {
        Gate::authorize('inventory.disposals.post');
        abort_unless($request->user()->canAccessWarehouse((int)$stockDisposal->warehouse_id),403);
        $row=DB::transaction(function()use($request,$stockDisposal):StockDisposal{
            $doc=StockDisposal::query()->lockForUpdate()->with('items')->findOrFail($stockDisposal->id);
            if($doc->status!=='approved')throw ValidationException::withMessages(['status'=>'Hanya dokumen approved yang dapat diposting.']);
            if((int)$doc->requested_by===(int)$request->user()->id||(int)$doc->approved_by===(int)$request->user()->id||$doc->items->contains(fn($i)=>(int)$i->inspected_by===(int)$request->user()->id))
                throw ValidationException::withMessages(['poster'=>'Poster harus berbeda dari requester, inspector, dan approver.']);
            $warehouse=Warehouse::query()->lockForUpdate()->findOrFail($doc->warehouse_id);
            foreach($doc->items->sortBy('stock_dimension_id') as $line){
                $dimension=StockDimension::query()->whereKey($line->stock_dimension_id)->lockForUpdate()->firstOrFail();
                app(StockOpnameFreezeService::class)->assertDimensionMovable((int)$dimension->id);
                $product=Product::query()->lockForUpdate()->findOrFail($dimension->product_id);
                $balance=StockBalance::query()->where('stock_dimension_id',$dimension->id)->lockForUpdate()->firstOrFail();
                $otherReserved=(string)StockDisposalItem::query()->where('stock_dimension_id',$dimension->id)->where('stock_disposal_id','!=',$doc->id)->whereHas('disposal',fn($q)=>$q->whereIn('status',['draft','submitted','approved']))->sum('disposal_quantity');
                $required=DecimalAmount::addQuantities((string)$line->disposal_quantity,$otherReserved);
                if(DecimalAmount::compareQuantities((string)$balance->qty_damaged,$required)<0||DecimalAmount::compareQuantities((string)$balance->on_hand,(string)$line->disposal_quantity)<0)
                    throw ValidationException::withMessages(['items'=>'Saldo damaged berubah atau sudah dicadangkan transaksi lain; posting dibatalkan.']);
                $method=$product->valuation_method??'fifo';
                $fifo=app(FifoCostLayerConsumptionService::class); $mwa=app(MwaValuationService::class);
                $plan=$method==='mwa'?$mwa->planOutbound((int)$warehouse->id,(int)$product->id,(string)$line->disposal_quantity):$fifo->planForOutbound((int)$dimension->id,(string)$line->disposal_quantity);
                if($plan===null)throw ValidationException::withMessages(['inventory_valuation'=>'Biaya FIFO belum tersedia; disposal ditahan sampai stok memiliki provenance biaya.']);
                $eventId=(string)Str::uuid(); $occurredAt=$doc->disposal_date->copy()->endOfDay();
                $ledger=StockLedger::query()->create([
                    'event_id'=>$eventId,'transaction_uuid'=>$eventId,'branch_id'=>$doc->branch_id,'stock_dimension_id'=>$dimension->id,
                    'warehouse_id'=>$warehouse->id,'product_id'=>$product->id,'variant_id'=>$dimension->variant_id,
                    'movement_type'=>'stock_disposal_out','quantity_delta'=>'-'.$line->disposal_quantity,
                    'qty_in'=>'0.000000','qty_out'=>$line->disposal_quantity,'unit_cost'=>$plan['unit_cost'],'total_cost'=>$plan['total_cost'],
                    'source_type'=>'stock_disposal','source_id'=>$doc->id,'source_line_id'=>$line->id,'source_reference'=>$doc->document_no,
                    'reason'=>'Stock Disposal '.$doc->document_no.' - '.$line->reason,'created_by'=>$request->user()->id,
                    'occurred_at'=>$occurredAt,'transaction_date'=>$occurredAt,'posted_at'=>now(),
                ]);
                app(\App\Services\Inventory\StockConditionBalanceService::class)->decreaseOnHand(
                    (int) $dimension->id, (string) $line->disposal_quantity, 'damaged',
                    'stock_disposal', (int) $doc->id, (int) $line->id, (int) $request->user()->id
                );
                if($method==='mwa')$mwa->recordOutbound($plan,$ledger,(int)$request->user()->id,'stock_disposal',(int)$doc->id,(int)$line->id,'stock_disposal_out');
                else $fifo->recordOutboundConsumption($plan,$ledger,(int)$request->user()->id,'stock_disposal',(int)$doc->id,(int)$line->id,'stock_disposal_out');
                $this->event($doc,'posted_line',(int)$request->user()->id,['stock_ledger_id'=>$ledger->id,'total_cost_base'=>$plan['total_cost']],$line);
            }
            $doc->update(['status'=>'posted','posted_by'=>$request->user()->id,'posted_at'=>now()]);
            $this->event($doc,'posted',(int)$request->user()->id);
            return $doc->fresh('items');
        },3);
        return response()->json(['success'=>true,'data'=>$row]);
    }

    public function cancel(Request $request, StockDisposal $stockDisposal): JsonResponse
    {
        Gate::authorize('inventory.disposals.manage');
        abort_unless($request->user()->canAccessWarehouse((int)$stockDisposal->warehouse_id),403);
        $row=DB::transaction(function()use($request,$stockDisposal):StockDisposal{
            $doc=StockDisposal::query()->lockForUpdate()->findOrFail($stockDisposal->id);
            if(!in_array($doc->status,['draft','submitted'],true))throw ValidationException::withMessages(['status'=>'Dokumen pada status ini tidak dapat dibatalkan.']);
            $doc->update(['status'=>'cancelled']);
            $this->event($doc,'cancelled',(int)$request->user()->id);
            return $doc->fresh();
        },3);
        return response()->json(['success'=>true,'data'=>$row]);
    }

    private function event(StockDisposal $doc,string $type,int $actorId,array $metadata=[],?StockDisposalItem $item=null):void
    {
        StockDisposalEvent::query()->create(['stock_disposal_id'=>$doc->id,'stock_disposal_item_id'=>$item?->id,'event_type'=>$type,'actor_id'=>$actorId,'metadata'=>$metadata?:null,'occurred_at'=>now()]);
    }
}
