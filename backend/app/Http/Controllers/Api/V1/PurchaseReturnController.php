<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\GoodsReceiptItemSerial;
use App\Models\PurchaseReturnItemSerial;
use App\Models\InventoryCostLayer;
use App\Models\InventoryCostLayerMovement;
use App\Models\InventoryReceiptCostResolution;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseReturn;
use App\Models\PurchaseReturnItem;
use App\Models\StockBalance;
use App\Models\StockLedger;
use App\Models\Warehouse;
use App\Support\DecimalAmount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PurchaseReturnController extends Controller
{
    public function options(Request $request): JsonResponse
    {
        Gate::authorize('purchasing.returns.view');
        $receipts = GoodsReceipt::query()->with(['purchaseOrder.supplier:id,code,name','warehouse:id,code,name','items.product:id,code,name,tracking_type,valuation_method','items.purchaseOrderItem:id,unit_price,unit_id','items.stockDimension:id,variant_id,location_id,batch_id,serial_id','items.serialLinks.serial:id,product_id,serial_no,status,current_stock_dimension_id','items.serialLinks.stockDimension:id,warehouse_id,product_id,serial_id'])
            ->where('status','posted')->whereHas('warehouse',fn($warehouse)=>$warehouse->visibleTo($request->user()))
            ->latest('id')->limit(100)->get();
        $inspectors = \App\Models\User::query()->whereHas('roles.permissions',fn($q)=>$q->where('code','purchasing.returns.inspect'))->get(['id','name']);
        $receipts->each(function($receipt)use($inspectors):void{$receipt->setAttribute('inspectors',$inspectors->filter(fn($user)=>$user->canAccessWarehouse((int)$receipt->warehouse_id))->values());});
        return response()->json(['success'=>true,'data'=>['goods_receipts'=>$receipts]]);
    }

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('purchasing.returns.view');
        $query = PurchaseReturn::query()->with(['supplier:id,code,name','warehouse:id,code,name','goodsReceipt:id,document_no'])->whereHas('warehouse', fn ($warehouse) => $warehouse->visibleTo($request->user()));
        if ($request->filled('status')) $query->where('status', $request->string('status'));
        if ($request->filled('supplier_id')) $query->where('supplier_id', $request->integer('supplier_id'));
        return response()->json(['success'=>true,'data'=>$query->latest('id')->paginate(25)]);
    }

    public function show(Request $request, PurchaseReturn $purchaseReturn): JsonResponse
    {
        Gate::authorize('purchasing.returns.view');
        abort_unless($request->user()->canAccessWarehouse((int) $purchaseReturn->warehouse_id), 403);
        return response()->json(['success'=>true,'data'=>$purchaseReturn->load(['supplier:id,code,name','warehouse:id,code,name','goodsReceipt:id,document_no','purchaseInvoice:id,document_no','items.product:id,code,name','items.goodsReceiptItem','items.dimension','items.serialAllocations.goodsReceiptItemSerial.serial','requester:id,name','approver:id,name'])]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('purchasing.returns.manage');
        $data = $request->validate([
            'goods_receipt_id'=>['required','integer','exists:goods_receipts,id'],
            'purchase_invoice_id'=>['nullable','integer','exists:purchase_invoices,id'],
            'return_date'=>['required','date'], 'notes'=>['nullable','string','max:2000'],
            'items'=>['required','array','min:1'], 'items.*.goods_receipt_item_id'=>['required','integer','distinct','exists:goods_receipt_items,id'],
            'items.*.quantity'=>['required','numeric','string','gt:0','decimal:0,6'],
            'items.*.serial_link_ids'=>['sometimes','array'], 'items.*.serial_link_ids.*'=>['integer','distinct','min:1'],
            'items.*.disposition'=>['required','in:restockable,quarantine,damaged'],
            'items.*.condition_code'=>['required','string','max:32'],
            'items.*.previously_issued'=>['required','boolean'], 'items.*.previously_used'=>['required','boolean'],
            'items.*.partially_consumed'=>['required','boolean'], 'items.*.inspection_outcome'=>['required','in:pass,conditional,fail'],
            'items.*.inspection_reason'=>['required','string','min:3','max:1000'], 'items.*.inspected_by'=>['required','integer','exists:users,id'],
            'items.*.evidence'=>['nullable','array'], 'items.*.evidence.*'=>['string','max:500'],
        ]);
        $return = DB::transaction(function () use ($request, $data): PurchaseReturn {
            $receipt = GoodsReceipt::query()->lockForUpdate()->with('purchaseOrder')->findOrFail($data['goods_receipt_id']);
            abort_unless($request->user()->canAccessWarehouse((int) $receipt->warehouse_id), 403);
            if ($receipt->status !== 'posted') throw ValidationException::withMessages(['goods_receipt_id'=>'Purchase Return hanya dapat dibuat dari Goods Receipt berstatus posted.']);
            $invoice = isset($data['purchase_invoice_id']) ? PurchaseInvoice::query()->findOrFail($data['purchase_invoice_id']) : null;
            if ($invoice && ((int) $invoice->supplier_id !== (int) $receipt->purchaseOrder->supplier_id || (int) $invoice->branch_id !== (int) $receipt->branch_id)) throw ValidationException::withMessages(['purchase_invoice_id'=>'Purchase Invoice harus milik supplier dan cabang Goods Receipt.']);
            $lines = GoodsReceiptItem::query()->where('goods_receipt_id',$receipt->id)->whereIn('id',collect($data['items'])->pluck('goods_receipt_item_id'))->with('purchaseOrderItem')->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($lines->count() !== count($data['items'])) throw ValidationException::withMessages(['items'=>'Semua baris harus berasal dari Goods Receipt yang dipilih.']);
            $document = PurchaseReturn::query()->create([
                'document_no'=>'PR-'.$receipt->document_no.'-'.Str::upper(Str::random(6)), 'supplier_id'=>$receipt->purchaseOrder->supplier_id,
                'branch_id'=>$receipt->branch_id, 'warehouse_id'=>$receipt->warehouse_id, 'goods_receipt_id'=>$receipt->id,
                'purchase_invoice_id'=>$invoice?->id, 'currency_id'=>$receipt->purchaseOrder->currency_id, 'return_date'=>$data['return_date'],
                'status'=>'draft','notes'=>$data['notes']??null,'requested_by'=>$request->user()->id,
            ]);
            $total='0.0000';
            foreach ($data['items'] as $line) {
                $inspector=\App\Models\User::query()->findOrFail($line['inspected_by']);
                if ((int)$inspector->id === (int)$request->user()->id || !$inspector->canAccessWarehouse((int)$receipt->warehouse_id) || !$inspector->hasPermission('purchasing.returns.inspect')) throw ValidationException::withMessages(['items'=>'Inspector harus pengguna lain yang memiliki izin inspeksi dan akses gudang.']);
                $source=$lines->get((int)$line['goods_receipt_item_id']);
                if ((int)$source->product_id !== (int)$source->purchaseOrderItem->product_id) throw ValidationException::withMessages(['items'=>'Produk sumber Goods Receipt tidak konsisten dengan Purchase Order.']);
                if ($line['partially_consumed']) throw ValidationException::withMessages(['items'=>'Barang yang telah dikonsumsi sebagian tidak memenuhi syarat retur.']);
                if ($line['previously_used'] && $line['inspection_outcome'] !== 'conditional') throw ValidationException::withMessages(['items'=>'Barang yang pernah digunakan harus melalui hasil inspeksi conditional dan persetujuan khusus.']);
                $serialLinks = $this->validatedSerialLinks($source, $line, (int) $receipt->warehouse_id);
                $already = (string) PurchaseReturnItem::query()->where('goods_receipt_item_id',$source->id)->whereHas('purchaseReturn',fn($q)=>$q->whereIn('status',['approved','posted']))->sum('return_quantity');
                $available = DecimalAmount::subtractQuantities((string)$source->qty_received,$already);
                if (DecimalAmount::compareQuantities((string)$line['quantity'],$available)>0) throw ValidationException::withMessages(['items'=>'Kuantitas retur melebihi kuantitas Goods Receipt yang belum diretur.']);
                $price=(string)$source->purchaseOrderItem->unit_price; $amount=DecimalAmount::lineTotal((string)$line['quantity'],$price); $total=DecimalAmount::add($total,$amount);
                $returnItem = $document->items()->create([
                    'goods_receipt_item_id'=>$source->id,'purchase_order_item_id'=>$source->purchase_order_item_id,'product_id'=>$source->product_id,'unit_id'=>$source->unit_id,
                    'stock_dimension_id'=>$source->stock_dimension_id,'received_quantity_snapshot'=>$source->qty_received,'return_quantity'=>$line['quantity'],
                    'disposition'=>$line['disposition'],'condition_code'=>$line['condition_code'],'previously_issued'=>$line['previously_issued'],
                    'previously_used'=>$line['previously_used'],'partially_consumed'=>$line['partially_consumed'],'inspection_outcome'=>$line['inspection_outcome'],
                    'inspection_reason'=>$line['inspection_reason'],'evidence'=>$line['evidence']??null,'inspected_by'=>$inspector->id,'inspected_at'=>now(),
                    'unit_price_snapshot'=>$price,'creditable_amount'=>$amount,
                ]);
                if ($serialLinks !== []) $returnItem->serialAllocations()->createMany(array_map(fn ($link) => ['goods_receipt_item_serial_id' => $link->id], $serialLinks));
            }
            $document->update(['creditable_amount'=>$total]);
            return $document;
        },3);
        return response()->json(['success'=>true,'data'=>$return->load('items.serialAllocations')],201);
    }


    public function update(Request $request, PurchaseReturn $purchaseReturn): JsonResponse
    {
        Gate::authorize('purchasing.returns.manage');
        abort_unless($request->user()->canAccessWarehouse((int) $purchaseReturn->warehouse_id), 403);
        $data = $request->validate([
            'purchase_invoice_id'=>['nullable','integer','exists:purchase_invoices,id'],
            'return_date'=>['required','date'], 'notes'=>['nullable','string','max:2000'],
            'items'=>['required','array','min:1'], 'items.*.goods_receipt_item_id'=>['required','integer','distinct','exists:goods_receipt_items,id'],
            'items.*.quantity'=>['required','numeric','string','gt:0','decimal:0,6'],
            'items.*.serial_link_ids'=>['sometimes','array'], 'items.*.serial_link_ids.*'=>['integer','distinct','min:1'],
            'items.*.disposition'=>['required','in:restockable,quarantine,damaged'],
            'items.*.condition_code'=>['required','string','max:32'],
            'items.*.previously_issued'=>['required','boolean'], 'items.*.previously_used'=>['required','boolean'],
            'items.*.partially_consumed'=>['required','boolean'], 'items.*.inspection_outcome'=>['required','in:pass,conditional,fail'],
            'items.*.inspection_reason'=>['required','string','min:3','max:1000'], 'items.*.inspected_by'=>['required','integer','exists:users,id'],
            'items.*.evidence'=>['nullable','array'], 'items.*.evidence.*'=>['string','max:500'],
        ]);

        $row = DB::transaction(function () use ($request, $purchaseReturn, $data): PurchaseReturn {
            $document = PurchaseReturn::query()->lockForUpdate()->findOrFail($purchaseReturn->id);
            if ($document->status !== 'draft') {
                throw ValidationException::withMessages(['status'=>'Hanya Purchase Return draft yang dapat diedit.']);
            }
            $receipt = GoodsReceipt::query()->lockForUpdate()->with('purchaseOrder')->findOrFail($document->goods_receipt_id);
            abort_unless($request->user()->canAccessWarehouse((int) $receipt->warehouse_id), 403);
            if ($receipt->status !== 'posted') {
                throw ValidationException::withMessages(['goods_receipt_id'=>'Purchase Return hanya dapat diedit selama Goods Receipt sumber berstatus posted.']);
            }

            $invoice = isset($data['purchase_invoice_id']) ? PurchaseInvoice::query()->findOrFail($data['purchase_invoice_id']) : null;
            if ($invoice && ((int) $invoice->supplier_id !== (int) $receipt->purchaseOrder->supplier_id || (int) $invoice->branch_id !== (int) $receipt->branch_id)) {
                throw ValidationException::withMessages(['purchase_invoice_id'=>'Purchase Invoice harus milik supplier dan cabang Goods Receipt.']);
            }
            $lines = GoodsReceiptItem::query()->where('goods_receipt_id', $receipt->id)
                ->whereIn('id', collect($data['items'])->pluck('goods_receipt_item_id'))
                ->with('purchaseOrderItem')->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($lines->count() !== count($data['items'])) {
                throw ValidationException::withMessages(['items'=>'Semua baris harus berasal dari Goods Receipt sumber Purchase Return.']);
            }

            $prepared = [];
            $total = '0.0000';
            foreach ($data['items'] as $line) {
                $inspector = \App\Models\User::query()->findOrFail($line['inspected_by']);
                if ((int) $inspector->id === (int) $request->user()->id || ! $inspector->canAccessWarehouse((int) $receipt->warehouse_id) || ! $inspector->hasPermission('purchasing.returns.inspect')) {
                    throw ValidationException::withMessages(['items'=>'Inspector harus pengguna lain yang memiliki izin inspeksi dan akses gudang.']);
                }
                $source = $lines->get((int) $line['goods_receipt_item_id']);
                if ((int) $source->product_id !== (int) $source->purchaseOrderItem->product_id) {
                    throw ValidationException::withMessages(['items'=>'Produk sumber Goods Receipt tidak konsisten dengan Purchase Order.']);
                }
                if ($line['partially_consumed']) {
                    throw ValidationException::withMessages(['items'=>'Barang yang telah dikonsumsi sebagian tidak memenuhi syarat retur.']);
                }
                if ($line['previously_used'] && $line['inspection_outcome'] !== 'conditional') {
                    throw ValidationException::withMessages(['items'=>'Barang yang pernah digunakan harus melalui hasil inspeksi conditional dan persetujuan khusus.']);
                }
                $serialLinks = $this->validatedSerialLinks($source, $line, (int) $receipt->warehouse_id, (int) $document->id);
                $already = (string) PurchaseReturnItem::query()->where('goods_receipt_item_id', $source->id)
                    ->whereHas('purchaseReturn', fn ($query) => $query->whereIn('status', ['approved', 'posted']))
                    ->sum('return_quantity');
                $available = DecimalAmount::subtractQuantities((string) $source->qty_received, $already);
                if (DecimalAmount::compareQuantities((string) $line['quantity'], $available) > 0) {
                    throw ValidationException::withMessages(['items'=>'Kuantitas retur melebihi kuantitas Goods Receipt yang belum dicadangkan.']);
                }
                $price = (string) $source->purchaseOrderItem->unit_price;
                $amount = DecimalAmount::lineTotal((string) $line['quantity'], $price);
                $total = DecimalAmount::add($total, $amount);
                $prepared[] = [$source, $inspector, $line, $price, $amount, $serialLinks];
            }

            $document->items()->delete();
            foreach ($prepared as [$source, $inspector, $line, $price, $amount, $serialLinks]) {
                $returnItem = $document->items()->create([
                    'goods_receipt_item_id'=>$source->id, 'purchase_order_item_id'=>$source->purchase_order_item_id,
                    'product_id'=>$source->product_id, 'unit_id'=>$source->unit_id, 'stock_dimension_id'=>$source->stock_dimension_id,
                    'received_quantity_snapshot'=>$source->qty_received, 'return_quantity'=>$line['quantity'],
                    'disposition'=>$line['disposition'], 'condition_code'=>$line['condition_code'],
                    'previously_issued'=>$line['previously_issued'], 'previously_used'=>$line['previously_used'],
                    'partially_consumed'=>$line['partially_consumed'], 'inspection_outcome'=>$line['inspection_outcome'],
                    'inspection_reason'=>$line['inspection_reason'], 'evidence'=>$line['evidence'] ?? null,
                    'inspected_by'=>$inspector->id, 'inspected_at'=>now(), 'unit_price_snapshot'=>$price, 'creditable_amount'=>$amount,
                ]);
                if ($serialLinks !== []) $returnItem->serialAllocations()->createMany(array_map(fn ($link) => ['goods_receipt_item_serial_id' => $link->id], $serialLinks));
            }
            $document->update([
                'purchase_invoice_id'=>$invoice?->id, 'return_date'=>$data['return_date'],
                'notes'=>$data['notes'] ?? null, 'creditable_amount'=>$total,
            ]);
            return $document->fresh()->load('items.serialAllocations');
        }, 3);

        return response()->json(['success'=>true,'data'=>$row]);
    }

    public function submit(Request $request, PurchaseReturn $purchaseReturn): JsonResponse
    {
        Gate::authorize('purchasing.returns.manage');
        abort_unless($request->user()->canAccessWarehouse((int)$purchaseReturn->warehouse_id),403);
        $row=DB::transaction(function()use($request,$purchaseReturn):PurchaseReturn{
            $row=PurchaseReturn::query()->lockForUpdate()->with('items')->findOrFail($purchaseReturn->id);
            if($row->status!=='draft'||$row->items->isEmpty())throw ValidationException::withMessages(['status'=>'Hanya draft retur dengan item inspeksi yang dapat diajukan.']);
            if($row->items->contains(fn($item)=>$item->partially_consumed||($item->previously_used&&$item->inspection_outcome!=='conditional')))throw ValidationException::withMessages(['items'=>'Ada item yang tidak memenuhi syarat inspeksi retur.']);
            $row->update(['status'=>'submitted']); return $row->fresh();
        },3);
        return response()->json(['success'=>true,'data'=>$row]);
    }

    public function approve(Request $request, PurchaseReturn $purchaseReturn): JsonResponse
    {
        Gate::authorize('purchasing.returns.approve');
        abort_unless($request->user()->canAccessWarehouse((int)$purchaseReturn->warehouse_id),403);
        $row=DB::transaction(function()use($request,$purchaseReturn):PurchaseReturn{
            $row=PurchaseReturn::query()->lockForUpdate()->with('items')->findOrFail($purchaseReturn->id);
            if($row->status!=='submitted')throw ValidationException::withMessages(['status'=>'Hanya retur submitted yang dapat disetujui.']);
            if((int)$row->requested_by===(int)$request->user()->id||$row->items->contains(fn($item)=>(int)$item->inspected_by===(int)$request->user()->id))throw ValidationException::withMessages(['approver'=>'Approver harus berbeda dari requester dan inspector.']);
            GoodsReceipt::query()->lockForUpdate()->findOrFail($row->goods_receipt_id);
            foreach($row->items as $item){
                $source=GoodsReceiptItem::query()->whereKey($item->goods_receipt_item_id)->lockForUpdate()->firstOrFail();
                $reserved=(string)PurchaseReturnItem::query()->where('goods_receipt_item_id',$source->id)->where('purchase_return_id','!=',$row->id)->whereHas('purchaseReturn',fn($q)=>$q->whereIn('status',['approved','posted']))->sum('return_quantity');
                if(DecimalAmount::compareQuantities(DecimalAmount::addQuantities($reserved,(string)$item->return_quantity),(string)$source->qty_received)>0)throw ValidationException::withMessages(['items'=>'Kuantitas retur telah dicadangkan oleh Purchase Return lain.']);
                $product = $item->product()->firstOrFail();
                if ($product->tracking_type === 'serial' && $product->valuation_method === 'fifo') {
                    $allocations = $item->serialAllocations()->with('goodsReceiptItemSerial.serial','goodsReceiptItemSerial.stockDimension')->lockForUpdate()->get();
                    if (count($allocations) !== (int) $item->return_quantity || DecimalAmount::compareQuantities((string) $item->return_quantity, (string) (int) $item->return_quantity) !== 0) throw ValidationException::withMessages(['items'=>'Jumlah serial FIFO harus sama dengan kuantitas retur dalam unit utuh.']);
                    foreach ($allocations as $allocation) {
                        $link = GoodsReceiptItemSerial::query()->whereKey($allocation->goods_receipt_item_serial_id)->lockForUpdate()->firstOrFail();
                        $serial = \App\Models\SerialNumber::query()->whereKey($link->serial_id)->lockForUpdate()->firstOrFail();
                        $dimension = \App\Models\StockDimension::query()->whereKey($link->stock_dimension_id)->lockForUpdate()->firstOrFail();
                        if ((int) $link->goods_receipt_item_id !== (int) $source->id || (int) $serial->product_id !== (int) $item->product_id || (int) $serial->current_stock_dimension_id !== (int) $link->stock_dimension_id || (int) $dimension->warehouse_id !== (int) $row->warehouse_id || (int) $dimension->product_id !== (int) $item->product_id || (int) $dimension->serial_id !== (int) $serial->id) throw ValidationException::withMessages(['items'=>'Serial tidak lagi berada pada dimensi gudang Goods Receipt asal. Transfer kembali ke gudang dan dimensi penerimaan sebelum menyetujui retur.']);
                        $used = PurchaseReturnItemSerial::query()->where('goods_receipt_item_serial_id', $link->id)->whereHas('purchaseReturnItem.purchaseReturn', fn ($q) => $q->where('id', '!=', $row->id)->whereIn('status', ['approved','posted']))->exists();
                        if ($used) throw ValidationException::withMessages(['items'=>'Serial telah dialokasikan pada Purchase Return lain yang disetujui atau diposting.']);
                        app(\App\Services\Inventory\StockOpnameFreezeService::class)->assertDimensionMovable((int) $dimension->id);
                        $balance = StockBalance::query()->where('stock_dimension_id', $dimension->id)->lockForUpdate()->first();
                        if (! $balance
                            || DecimalAmount::compareQuantities((string) $balance->on_hand, '1.000000') < 0
                            || DecimalAmount::compareQuantities((string) $balance->reserved_quantity, '0') > 0
                            || DecimalAmount::compareQuantities((string) $balance->qty_quarantine, '0') > 0
                            || DecimalAmount::compareQuantities((string) $balance->qty_damaged, '0') > 0
                            || DecimalAmount::compareQuantities((string) $balance->available_quantity, '1.000000') < 0) {
                            throw ValidationException::withMessages(['items'=>'Serial tidak memiliki tepat satu unit stok tersedia untuk dikarantina, atau masih terikat reservation/transaksi lain.']);
                        }
                        app(\App\Services\Inventory\StockConditionBalanceService::class)->reclassify(
                            (int) $dimension->id, 'available', 'quarantine', '1.000000',
                            'purchase_return_quarantine', (int) $row->id, (int) $item->id,
                            (int) $request->user()->id,
                            ['stage'=>'approval','serial_id'=>(int) $serial->id,'goods_receipt_item_serial_id'=>(int) $link->id]
                        );
                    }
                }
                if($item->disposition==='damaged')throw ValidationException::withMessages(['items'=>'Disposition damaged/scrap belum dapat disetujui sebelum alur otorisasi Stock Disposal tersedia.']);
            }
            $row->update(['status'=>'approved','approved_by'=>$request->user()->id,'approved_at'=>now()]); return $row->fresh();
        },3);
        return response()->json(['success'=>true,'data'=>$row]);
    }

    public function post(Request $request, PurchaseReturn $purchaseReturn): JsonResponse
    {
        Gate::authorize('purchasing.returns.post');
        abort_unless($request->user()->canAccessWarehouse((int)$purchaseReturn->warehouse_id),403);
        $row=DB::transaction(function()use($request,$purchaseReturn):PurchaseReturn{
            $row=PurchaseReturn::query()->lockForUpdate()->with('items')->findOrFail($purchaseReturn->id);
            if($row->status!=='approved')throw ValidationException::withMessages(['status'=>'Hanya Purchase Return approved yang dapat diposting.']);
            if((int)$row->requested_by===(int)$request->user()->id||(int)$row->approved_by===(int)$request->user()->id||$row->items->contains(fn($item)=>(int)$item->inspected_by===(int)$request->user()->id))throw ValidationException::withMessages(['poster'=>'Poster harus berbeda dari requester, inspector, dan approver.']);
            $receipt=GoodsReceipt::query()->lockForUpdate()->findOrFail($row->goods_receipt_id);
            foreach($row->items as $item){
                $source=GoodsReceiptItem::query()->lockForUpdate()->findOrFail($item->goods_receipt_item_id);
                $returned=(string)PurchaseReturnItem::query()->where('goods_receipt_item_id',$source->id)->whereHas('purchaseReturn',fn($q)=>$q->where('status','posted'))->sum('return_quantity');
                if(DecimalAmount::compareQuantities(DecimalAmount::addQuantities($returned,(string)$item->return_quantity),(string)$source->qty_received)>0)throw ValidationException::withMessages(['items'=>'Kuantitas retur telah digunakan oleh transaksi lain; posting dibatalkan.']);
                $dimensionId=$source->stock_dimension_id;
                if(!$dimensionId)throw ValidationException::withMessages(['items'=>'Dimensi stok sumber belum tersedia; posting retur ditahan.']);
                $balance=StockBalance::query()->where('stock_dimension_id',$dimensionId)->lockForUpdate()->firstOrFail();
                $product=$item->product()->firstOrFail(); $qty=(string)$item->return_quantity; $unitCost=null; $totalCost=null;
                if($product->valuation_method==='mwa'){
                    $resolutions=InventoryReceiptCostResolution::query()->where('goods_receipt_item_id',$source->id)->get();
                    $resolvedQty='0.000000';$resolvedValue='0.0000';foreach($resolutions as $resolution){$resolvedQty=DecimalAmount::addQuantities($resolvedQty,(string)$resolution->resolved_quantity);$resolvedValue=DecimalAmount::add($resolvedValue,(string)$resolution->base_total_cost);}
                    if(DecimalAmount::compareQuantities($resolvedQty,'0')<=0)throw ValidationException::withMessages(['valuation'=>'Biaya historis MWA untuk Goods Receipt belum tersedia.']);
                    $unitCost=bcdiv($resolvedValue,$resolvedQty,4);$totalCost=DecimalAmount::lineTotal($qty,$unitCost);
                }else{
                    if($product->tracking_type==='serial')throw ValidationException::withMessages(['valuation'=>'Retur FIFO serial menunggu alokasi layer per serial yang dapat ditelusuri.']);
                    $layers=InventoryCostLayer::query()->where('goods_receipt_item_id',$source->id)->orderBy('id')->lockForUpdate()->get();
                    if($layers->count()!==1)throw ValidationException::withMessages(['valuation'=>'Retur FIFO memerlukan satu layer biaya sumber yang dapat ditelusuri; layer kosong atau terpecah harus direkonsiliasi terlebih dahulu.']);
                    $sourceLayer=$layers->first();$unitCost=rtrim(rtrim((string)$sourceLayer->unit_cost_base,'0'),'.');$totalCost=DecimalAmount::lineTotal($qty,$unitCost);
                }
                $event=(string)Str::uuid();$ledger=StockLedger::query()->create([
                    'event_id'=>$event,'transaction_uuid'=>$event,'branch_id'=>$row->branch_id,'stock_dimension_id'=>$dimensionId,'warehouse_id'=>$row->warehouse_id,'product_id'=>$item->product_id,'variant_id'=>$source->stockDimension?->variant_id,
                    'movement_type'=>'purchase_return_in','quantity_delta'=>$qty,'qty_in'=>$qty,'qty_out'=>'0.000000','unit_cost'=>$unitCost,'total_cost'=>$totalCost,
                    'source_type'=>'purchase_return','source_id'=>$row->id,'source_line_id'=>$item->id,'source_reference'=>$row->document_no,'reason'=>'Purchase Return '.$row->document_no.' - '.$item->disposition,
                    'created_by'=>$request->user()->id,'occurred_at'=>$row->return_date->copy()->endOfDay(),'transaction_date'=>$row->return_date->copy()->endOfDay(),'posted_at'=>now(),
                ]);
                $condition = match ($item->disposition) {
                    'quarantine' => 'quarantine',
                    'damaged' => 'damaged',
                    default => 'available',
                };
                app(\App\Services\Inventory\StockConditionBalanceService::class)->increaseOnHand(
                    (int) $dimensionId, $qty, $condition, 'purchase_return', (int) $row->id,
                    (int) $item->id, (int) $request->user()->id, ['disposition' => $item->disposition]
                );
                if($product->valuation_method==='mwa'){app(\App\Services\Inventory\MwaValuationService::class)->receive((int)$row->warehouse_id,(int)$item->product_id,$qty,$totalCost,(int)$request->user()->id,'purchase_return',(int)$row->id,(int)$item->id,ledger:$ledger,movementType:'purchase_return_in');}
                else{$sourceLayer=$layers->first();$newLayer=InventoryCostLayer::query()->create(['receipt_cost_resolution_id'=>$sourceLayer->receipt_cost_resolution_id,'source_cost_layer_id'=>$sourceLayer->id,'goods_receipt_item_id'=>$source->id,'stock_dimension_id'=>$dimensionId,'product_id'=>$item->product_id,'branch_id'=>$row->branch_id,'warehouse_id'=>$row->warehouse_id,'layer_date'=>$row->return_date,'received_quantity'=>$qty,'remaining_quantity'=>$qty,'unit_cost_base'=>$unitCost,'original_total_cost_base'=>$totalCost,'status'=>'open']);InventoryCostLayerMovement::query()->create(['event_id'=>(string)Str::uuid(),'cost_layer_id'=>$newLayer->id,'stock_ledger_id'=>$ledger->id,'movement_type'=>'purchase_return_in','quantity_in'=>$qty,'quantity_out'=>'0.000000','unit_cost_base'=>$unitCost,'total_cost_base'=>$totalCost,'source_type'=>'purchase_return','source_id'=>$row->id,'source_line_id'=>$item->id,'created_by'=>$request->user()->id,'occurred_at'=>$row->return_date->copy()->endOfDay()]);}
                $item->update(['base_unit_cost_snapshot'=>$unitCost,'base_total_cost_snapshot'=>$totalCost]);
            }
            $row->update(['status'=>'posted','posted_at'=>now()]);return $row->fresh();
        },3);
        return response()->json(['success'=>true,'data'=>$row->load('items.serialAllocations')]);
    }

    public function dispatchSerials(Request $request, PurchaseReturn $purchaseReturn): JsonResponse
    {
        Gate::authorize('purchasing.returns.dispatch');
        abort_unless($request->user()->canAccessWarehouse((int) $purchaseReturn->warehouse_id), 403);

        $dispatch = DB::transaction(function () use ($request, $purchaseReturn) {
            $return = PurchaseReturn::query()->lockForUpdate()->with('items')->findOrFail($purchaseReturn->id);
            if ($return->status !== 'approved') {
                throw ValidationException::withMessages(['status' => 'Dispatch hanya dapat dilakukan untuk Purchase Return berstatus approved.']);
            }
            if ((int) $return->requested_by === (int) $request->user()->id || (int) $return->approved_by === (int) $request->user()->id) {
                throw ValidationException::withMessages(['dispatcher' => 'Dispatcher harus berbeda dari requester dan approver Purchase Return.']);
            }
            if (\App\Models\SupplierReturnDispatch::query()->where('purchase_return_id', $return->id)->exists()) {
                throw ValidationException::withMessages(['dispatch' => 'Purchase Return ini sudah memiliki Supplier Return Dispatch.']);
            }
            if ($return->items->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'Purchase Return tidak memiliki item untuk dispatch.']);
            }

            $prepared = [];
            foreach ($return->items as $item) {
                $product = $item->product()->firstOrFail();
                if ($product->tracking_type !== 'serial' || $product->valuation_method !== 'fifo') {
                    throw ValidationException::withMessages(['items' => 'CHG-ERP-037C hanya memproses item serial-tracked dengan valuasi FIFO.']);
                }
                if (DecimalAmount::compareQuantities((string) $item->return_quantity, (string) (int) $item->return_quantity) !== 0) {
                    throw ValidationException::withMessages(['items' => 'Kuantitas serial FIFO harus berupa unit utuh.']);
                }
                $allocations = PurchaseReturnItemSerial::query()->where('purchase_return_item_id', $item->id)->orderBy('id')->lockForUpdate()->get();
                if ($allocations->count() !== (int) $item->return_quantity || $allocations->isEmpty()) {
                    throw ValidationException::withMessages(['items' => 'Dispatch wajib mencakup seluruh alokasi serial pada setiap item.']);
                }
                foreach ($allocations as $allocation) {
                    $link = GoodsReceiptItemSerial::query()->whereKey($allocation->goods_receipt_item_serial_id)->lockForUpdate()->firstOrFail();
                    $serial = \App\Models\SerialNumber::query()->whereKey($link->serial_id)->lockForUpdate()->firstOrFail();
                    $dimension = \App\Models\StockDimension::query()->whereKey($link->stock_dimension_id)->lockForUpdate()->firstOrFail();
                    if ((int) $link->goods_receipt_item_id !== (int) $item->goods_receipt_item_id
                        || (int) $serial->product_id !== (int) $item->product_id
                        || (int) $serial->current_stock_dimension_id !== (int) $link->stock_dimension_id
                        || (int) $dimension->warehouse_id !== (int) $return->warehouse_id
                        || (int) $dimension->product_id !== (int) $item->product_id
                        || (int) $dimension->serial_id !== (int) $serial->id) {
                        throw ValidationException::withMessages(['items' => 'Serial harus masih berada pada dimensi Goods Receipt asal saat dispatch.']);
                    }
                    app(\App\Services\Inventory\StockOpnameFreezeService::class)->assertDimensionMovable((int) $dimension->id);
                    $balance = StockBalance::query()->where('stock_dimension_id', $dimension->id)->lockForUpdate()->first();
                    $condition = \App\Models\StockConditionBalance::query()->where('stock_dimension_id', $dimension->id)->where('condition_code', 'quarantine')->lockForUpdate()->first();
                    if (!$balance || !$condition
                        || DecimalAmount::compareQuantities((string) $balance->on_hand, '1') !== 0
                        || DecimalAmount::compareQuantities((string) $balance->qty_quarantine, '1') !== 0
                        || DecimalAmount::compareQuantities((string) $balance->reserved_quantity, '0') !== 0
                        || DecimalAmount::compareQuantities((string) $condition->quantity, '1') !== 0) {
                        throw ValidationException::withMessages(['items' => 'Saldo serial harus tepat satu unit, seluruhnya quarantine, dan tidak memiliki reservation.']);
                    }
                    $layers = InventoryCostLayer::query()->where('goods_receipt_item_id', $item->goods_receipt_item_id)
                        ->where('stock_dimension_id', $dimension->id)->where('status', 'open')->lockForUpdate()->get();
                    if ($layers->count() !== 1 || DecimalAmount::compareQuantities((string) $layers->first()->remaining_quantity, '1') !== 0) {
                        throw ValidationException::withMessages(['valuation' => 'Dispatch memerlukan tepat satu layer FIFO asal dengan remaining quantity satu unit untuk setiap serial.']);
                    }
                    $layer = $layers->first();
                    $receiptMovements = \App\Models\InventoryCostLayerMovement::query()
                        ->where('cost_layer_id', $layer->id)->where('movement_type', 'receipt')
                        ->whereNotNull('stock_ledger_id')->lockForUpdate()->get();
                    if ($receiptMovements->count() !== 1) {
                        throw ValidationException::withMessages(['valuation' => 'Layer FIFO serial harus memiliki tepat satu movement penerimaan yang terhubung ke Stock Ledger Goods Receipt.']);
                    }
                    $receiptLedger = StockLedger::query()->whereKey($receiptMovements->first()->stock_ledger_id)->lockForUpdate()->first();
                    if (!$receiptLedger || $receiptLedger->source_type !== 'goods_receipt'
                        || (int) $receiptLedger->source_id !== (int) $item->purchaseReturn->goods_receipt_id
                        || (int) $receiptLedger->source_line_id !== (int) $item->goods_receipt_item_id
                        || (int) $receiptLedger->stock_dimension_id !== (int) $dimension->id
                        || (int) $receiptLedger->warehouse_id !== (int) $return->warehouse_id
                        || (int) $receiptLedger->product_id !== (int) $item->product_id
                        || DecimalAmount::compareQuantities((string) $receiptLedger->qty_in, '1') !== 0) {
                        throw ValidationException::withMessages(['valuation' => 'Provenance layer FIFO tidak cocok dengan Stock Ledger Goods Receipt untuk serial dan dimensi asal.']);
                    }
                    $prepared[] = [$item, $allocation, $serial, $dimension, $balance, $layer];
                }
            }

            $document = \App\Models\SupplierReturnDispatch::query()->create([
                'document_no' => 'SRD-' . $return->document_no,
                'purchase_return_id' => $return->id,
                'warehouse_id' => $return->warehouse_id,
                'dispatched_at' => now(),
                'dispatched_by' => $request->user()->id,
            ]);

            foreach ($prepared as [$item, $allocation, $serial, $dimension, $balance, $layer]) {
                $unitCost = (string) $layer->unit_cost_base;
                $totalCost = bcmul('1.000000', $unitCost, 4);
                $event = (string) Str::uuid();
                $ledger = StockLedger::query()->create([
                    'event_id' => $event, 'transaction_uuid' => $event, 'branch_id' => $return->branch_id,
                    'stock_dimension_id' => $dimension->id, 'warehouse_id' => $return->warehouse_id,
                    'product_id' => $item->product_id, 'variant_id' => $dimension->variant_id,
                    'movement_type' => 'supplier_return_out', 'quantity_delta' => '-1.000000',
                    'qty_in' => '0.000000', 'qty_out' => '1.000000', 'unit_cost' => $unitCost, 'total_cost' => $totalCost,
                    'source_type' => 'supplier_return_dispatch', 'source_id' => $document->id,
                    'source_line_id' => $allocation->id, 'source_reference' => $document->document_no,
                    'reason' => 'Supplier Return Dispatch ' . $document->document_no,
                    'created_by' => $request->user()->id, 'occurred_at' => $document->dispatched_at,
                    'transaction_date' => $document->dispatched_at, 'posted_at' => now(),
                ]);
                app(\App\Services\Inventory\StockConditionBalanceService::class)->decreaseOnHand(
                    (int) $dimension->id, '1.000000', 'quarantine', 'supplier_return_dispatch',
                    (int) $document->id, (int) $allocation->id, (int) $request->user()->id,
                    ['serial_id' => (int) $serial->id, 'purchase_return_id' => (int) $return->id]
                );
                $plan = ['allocations' => [['layer' => $layer, 'quantity' => '1.000000', 'total_cost' => $totalCost, 'unit_cost' => $unitCost]]];
                app(\App\Services\Inventory\FifoCostLayerConsumptionService::class)->recordOutboundConsumption(
                    $plan, $ledger, (int) $request->user()->id, 'supplier_return_dispatch', (int) $document->id,
                    (int) $allocation->id, 'supplier_return_out'
                );
                \App\Models\SerialNumber::query()->whereKey($serial->id)->update([
                    'current_stock_dimension_id' => null, 'updated_by' => $request->user()->id, 'updated_at' => now(),
                ]);
                \App\Models\SupplierReturnDispatchSerial::query()->create([
                    'supplier_return_dispatch_id' => $document->id, 'purchase_return_item_serial_id' => $allocation->id,
                    'stock_ledger_id' => $ledger->id, 'cost_layer_id' => $layer->id, 'serial_id' => $serial->id,
                    'quantity' => '1.000000', 'unit_cost_base' => $unitCost, 'total_cost_base' => $totalCost,
                ]);
            }

            return $document->load(['serials.serial', 'serials.ledger', 'serials.costLayer']);
        }, 3);

        return response()->json(['success' => true, 'data' => $dispatch], 201);
    }
    public function cancel(Request $request, PurchaseReturn $purchaseReturn): JsonResponse
    {
        Gate::authorize('purchasing.returns.manage');
        abort_unless($request->user()->canAccessWarehouse((int)$purchaseReturn->warehouse_id),403);
        $row=DB::transaction(function()use($purchaseReturn):PurchaseReturn{$row=PurchaseReturn::query()->lockForUpdate()->findOrFail($purchaseReturn->id);if(!in_array($row->status,['draft','submitted'],true))throw ValidationException::withMessages(['status'=>'Hanya draft atau submitted yang dapat dibatalkan.']);$row->update(['status'=>'cancelled']);return $row->fresh();},3);
        return response()->json(['success'=>true,'data'=>$row]);
    }

    /** @return array<int, GoodsReceiptItemSerial> */
    private function validatedSerialLinks(GoodsReceiptItem $source, array $line, int $warehouseId, ?int $excludeReturnId = null): array
    {
        $product = $source->product()->firstOrFail();
        $requiresSerials = $product->tracking_type === 'serial' && $product->valuation_method === 'fifo';
        $serialIds = array_values(array_unique(array_map('intval', $line['serial_link_ids'] ?? [])));
        if (! $requiresSerials) {
            if ($serialIds !== []) throw ValidationException::withMessages(['items'=>'Pemilihan serial hanya berlaku untuk produk serial dengan metode valuasi FIFO.']);
            return [];
        }
        $quantity = (string) $line['quantity'];
        if (DecimalAmount::compareQuantities($quantity, (string) (int) $quantity) !== 0 || count($serialIds) !== (int) $quantity || $serialIds === []) {
            throw ValidationException::withMessages(['items'=>'Untuk produk serial FIFO, pilih serial sebanyak kuantitas retur dalam unit utuh.']);
        }
        $links = GoodsReceiptItemSerial::query()->where('goods_receipt_item_id', $source->id)->whereIn('id', $serialIds)->orderBy('id')->lockForUpdate()->get();
        if ($links->count() !== count($serialIds)) throw ValidationException::withMessages(['items'=>'Semua serial harus terdaftar pada baris Goods Receipt yang dipilih.']);
        $links->load(['serial','stockDimension']);
        foreach ($links as $link) {
            $serial = $link->serial;
            $dimension = $link->stockDimension;
            if (! $serial || ! $dimension || (int) $serial->product_id !== (int) $source->product_id || (int) $serial->current_stock_dimension_id !== (int) $link->stock_dimension_id || (int) $dimension->warehouse_id !== $warehouseId || (int) $dimension->product_id !== (int) $source->product_id || (int) $dimension->serial_id !== (int) $serial->id) {
                throw ValidationException::withMessages(['items'=>'Serial harus masih berada pada dimensi stok Goods Receipt asal. Jika sudah dipindahkan, transfer kembali terlebih dahulu.']);
            }
        }
        return $links->all();
    }
}
