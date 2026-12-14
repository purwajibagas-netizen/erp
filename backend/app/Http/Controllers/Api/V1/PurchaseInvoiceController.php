<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\GoodsReceiptItem;
use App\Models\MatchDispute;
use App\Models\OutboxMessage;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseInvoiceItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\ThreeWayMatchAllocation;
use App\Support\DecimalAmount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PurchaseInvoiceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('purchasing.invoices.view');
        $query = PurchaseInvoice::query()->with([
            'branch:id,code,name', 'supplier:id,code,name', 'currency:id,code,name',
            'items.product:id,code,name', 'items.unit:id,code,name',
        ]);
        if (! $request->user()->isSuperAdmin()) {
            $query->whereIn('branch_id', $request->user()->branchAccess()->select('branches.id'));
        }
        return $this->success($query->latest('id')->paginate(50));
    }

    public function show(Request $request, PurchaseInvoice $purchaseInvoice): JsonResponse
    {
        Gate::authorize('purchasing.invoices.view');
        abort_unless($request->user()->isSuperAdmin() || $request->user()->canAccessBranch((int) $purchaseInvoice->branch_id), 403);
        return $this->success(['purchase_invoice' => $purchaseInvoice->load([
            'branch:id,code,name', 'supplier:id,code,name', 'currency:id,code,name',
            'items.product:id,code,name', 'items.unit:id,code,name',
            'items.matchAllocations.purchaseOrderItem.purchaseOrder:id,document_no',
            'items.matchAllocations.goodsReceiptItem.goodsReceipt:id,document_no',
            'disputes',
        ])]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('purchasing.invoices.manage');
        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'supplier_invoice_no' => ['required', 'string', 'max:100'],
            'invoice_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:invoice_date'],
            'currency_id' => ['required', 'integer', 'exists:currencies,id'],
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.unit_id' => ['required', 'integer', 'exists:units,id'],
            'items.*.qty' => ['required', 'numeric', 'gt:0', 'decimal:0,6'],
            'items.*.unit_price' => ['required', 'numeric', 'gte:0', 'decimal:0,4'],
        ]);
        abort_unless($request->user()->isSuperAdmin() || $request->user()->canAccessBranch((int) $data['branch_id']), 403);

        $invoice = DB::transaction(function () use ($data, $request): PurchaseInvoice {
            $branch = DB::table('branches')->where('id', $data['branch_id'])->lockForUpdate()->first();
            abort_unless($branch && $branch->is_active, 422, 'Cabang harus aktif.');
            $supplier = DB::table('suppliers')->where('id', $data['supplier_id'])->lockForUpdate()->first();
            abort_unless($supplier && $supplier->is_active, 422, 'Supplier harus aktif.');
            $currency = DB::table('currencies')->where('id', $data['currency_id'])->first();
            abort_unless($currency && $currency->is_active, 422, 'Mata uang harus aktif.');
            $rate = $currency->code === 'IDR'
                ? '1.00000000'
                : DB::table('exchange_rates')
                    ->where('from_currency_id', $currency->id)
                    ->where('to_currency_id', function ($query): void {
                        $query->select('id')->from('currencies')->where('code', 'IDR')->limit(1);
                    })
                    ->whereDate('effective_date', '<=', $data['invoice_date'])
                    ->orderByDesc('effective_date')
                    ->value('rate');
            abort_if($rate === null, 422, 'Kurs mata uang ke IDR belum tersedia pada tanggal invoice.');

            $subtotal = '0.0000';
            $lines = [];
            foreach ($data['items'] as $index => $item) {
                $product = DB::table('products')->where('id', $item['product_id'])->first();
                $unit = DB::table('units')->where('id', $item['unit_id'])->first();
                abort_unless($product && $product->is_active && $product->is_purchasable, 422, 'Produk invoice harus aktif dan dapat dibeli.');
                abort_unless($unit && $unit->is_active, 422, 'Satuan invoice harus aktif.');
                $lineTotal = DecimalAmount::lineTotal((string) $item['qty'], (string) $item['unit_price']);
                $subtotal = DecimalAmount::add($subtotal, $lineTotal);
                $lines[] = ['line_no' => $index + 1, 'product_id' => $product->id, 'unit_id' => $unit->id, 'qty' => $item['qty'], 'unit_price' => $item['unit_price'], 'line_total' => $lineTotal];
            }

            $documentNo = 'PI-' . now()->format('Ymd') . '-' . Str::upper(Str::random(8));
            $header = PurchaseInvoice::query()->create([
                'document_no' => $documentNo, 'branch_id' => $branch->id, 'supplier_id' => $supplier->id,
                'supplier_invoice_no' => trim($data['supplier_invoice_no']), 'invoice_date' => $data['invoice_date'],
                'due_date' => $data['due_date'] ?? null, 'currency_id' => $currency->id,
                'exchange_rate' => $rate, 'status' => 'draft', 'matching_status' => 'unmatched',
                'subtotal' => $subtotal, 'tax_total' => '0.0000', 'grand_total' => $subtotal, 'created_by' => $request->user()->id,
            ]);
            foreach ($lines as $line) {
                $header->items()->create($line);
            }
            OutboxMessage::query()->create([
                'event_id' => (string) Str::uuid(), 'event_type' => 'PurchaseInvoiceDraftCreated',
                'aggregate_type' => 'purchase_invoice', 'aggregate_id' => (string) $header->id,
                'payload' => ['purchase_invoice_id' => $header->id, 'branch_id' => $header->branch_id, 'supplier_id' => $header->supplier_id],
                'occurred_at' => now(), 'available_at' => now(),
            ]);
            return $header->load(['branch:id,code,name', 'supplier:id,code,name', 'currency:id,code,name', 'items.product:id,code,name', 'items.unit:id,code,name']);
        }, 3);

        return $this->success(['purchase_invoice' => $invoice], 201);
    }

    public function match(Request $request, PurchaseInvoice $purchaseInvoice): JsonResponse
    {
        Gate::authorize('purchasing.invoices.manage');
        $data = $request->validate([
            'allocations' => ['required', 'array', 'min:1', 'max:1000'],
            'allocations.*.purchase_invoice_item_id' => ['required', 'integer', 'exists:purchase_invoice_items,id'],
            'allocations.*.purchase_order_item_id' => ['required', 'integer', 'exists:purchase_order_items,id'],
            'allocations.*.goods_receipt_item_id' => ['required', 'integer', 'exists:goods_receipt_items,id'],
            'allocations.*.matched_qty' => ['required', 'numeric', 'gt:0', 'decimal:0,6'],
        ]);

        $result = DB::transaction(function () use ($data, $request, $purchaseInvoice): PurchaseInvoice {
            $invoice = PurchaseInvoice::query()->lockForUpdate()->with('items')->findOrFail($purchaseInvoice->id);
            abort_unless($request->user()->isSuperAdmin() || $request->user()->canAccessBranch((int) $invoice->branch_id), 403);
            abort_unless($invoice->status === 'draft', 409, 'Hanya Purchase Invoice draft yang dapat di-match.');
            abort_if($invoice->matching_status === 'matched' || $invoice->matching_status === 'exception', 409, 'Matching invoice sudah pernah diproses.');

            $invoiceItems = $invoice->items->keyBy('id');
            $allocatedByInvoiceItem = [];
            $allocatedByPoItem = [];
            $allocatedByReceiptItem = [];
            $pending = [];
            $hasException = false;

            foreach ($data['allocations'] as $allocation) {
                $invoiceItem = $invoiceItems->get((int) $allocation['purchase_invoice_item_id']);
                abort_unless($invoiceItem, 422, 'Baris invoice harus berasal dari Purchase Invoice ini.');
                $poItem = PurchaseOrderItem::query()->lockForUpdate()->findOrFail($allocation['purchase_order_item_id']);
                $order = PurchaseOrder::query()->lockForUpdate()->findOrFail($poItem->purchase_order_id);
                abort_unless((int) $order->supplier_id === (int) $invoice->supplier_id && (int) $order->branch_id === (int) $invoice->branch_id, 422, 'PO harus berasal dari supplier dan cabang invoice.');
                abort_unless((int) $order->currency_id === (int) $invoice->currency_id && (string) $order->exchange_rate === (string) $invoice->exchange_rate, 422, 'Mata uang dan kurs invoice harus sama dengan PO sumber untuk matching yang konsisten.');
                abort_unless($order->status === 'received' || $order->status === 'partially_received', 422, 'PO harus sudah memiliki penerimaan.');
                abort_unless((int) $poItem->product_id === (int) $invoiceItem->product_id && (int) $poItem->unit_id === (int) $invoiceItem->unit_id, 422, 'Produk dan satuan invoice harus sesuai dengan PO.');

                $receiptItem = GoodsReceiptItem::query()->lockForUpdate()->findOrFail($allocation['goods_receipt_item_id']);
                $receipt = DB::table('goods_receipts')->where('id', $receiptItem->goods_receipt_id)->lockForUpdate()->first();
                abort_unless($receipt && $receipt->status === 'posted' && (int) $receipt->purchase_order_id === (int) $order->id, 422, 'Goods Receipt harus posted dan berasal dari PO yang sama.');
                abort_unless((int) $receiptItem->purchase_order_item_id === (int) $poItem->id, 422, 'Goods Receipt item tidak cocok dengan PO item.');

                $qty = (string) $allocation['matched_qty'];
                $allocatedByInvoiceItem[$invoiceItem->id] = DecimalAmount::addQuantities($allocatedByInvoiceItem[$invoiceItem->id] ?? '0', $qty);
                $allocatedByPoItem[$poItem->id] = DecimalAmount::addQuantities($allocatedByPoItem[$poItem->id] ?? '0', $qty);
                $allocatedByReceiptItem[$receiptItem->id] = DecimalAmount::addQuantities($allocatedByReceiptItem[$receiptItem->id] ?? '0', $qty);

                $amount = DecimalAmount::lineTotal($qty, (string) $invoiceItem->unit_price);
                $poAmount = DecimalAmount::lineTotal($qty, (string) $poItem->unit_price);
                $varianceAmount = DecimalAmount::compareAmounts($amount, $poAmount) === 0 ? '0.0000' : (DecimalAmount::compareAmounts($amount, $poAmount) > 0
                    ? DecimalAmount::subtractAmounts($amount, $poAmount)
                    : '-' . DecimalAmount::subtractAmounts($poAmount, $amount));
                $pending[] = [
                    'invoice_item' => $invoiceItem, 'po_item' => $poItem, 'receipt_item' => $receiptItem,
                    'qty' => $qty, 'amount' => $amount, 'variance_amount' => $varianceAmount,
                    'result_status' => DecimalAmount::compareAmounts($amount, $poAmount) === 0 ? 'matched' : 'exception',
                ];
                $hasException = $hasException || DecimalAmount::compareAmounts($amount, $poAmount) !== 0;
            }

            foreach ($invoiceItems as $invoiceItem) {
                $allocated = $allocatedByInvoiceItem[$invoiceItem->id] ?? '0.000000';
                abort_unless(DecimalAmount::compareQuantities($allocated, $invoiceItem->qty) === 0, 422, 'Seluruh kuantitas setiap baris invoice harus dialokasikan tepat ke PO dan Goods Receipt.');
            }
            foreach ($allocatedByPoItem as $poItemId => $allocated) {
                $poItem = PurchaseOrderItem::query()->lockForUpdate()->findOrFail($poItemId);
                $newInvoiced = DecimalAmount::addQuantities((string) $poItem->qty_invoiced, $allocated);
                abort_if(DecimalAmount::compareQuantities($newInvoiced, (string) $poItem->qty_received) > 0, 422, 'Kuantitas invoice melebihi kuantitas yang sudah diterima pada PO.');
            }
            foreach ($allocatedByReceiptItem as $receiptItemId => $allocated) {
                $receiptItem = GoodsReceiptItem::query()->lockForUpdate()->findOrFail($receiptItemId);
                $alreadyAllocated = (string) DB::table('three_way_match_allocations')->where('goods_receipt_item_id', $receiptItemId)->sum('matched_qty');
                $newTotal = DecimalAmount::addQuantities($alreadyAllocated, $allocated);
                abort_if(DecimalAmount::compareQuantities($newTotal, (string) $receiptItem->qty_received) > 0, 422, 'Alokasi invoice melebihi kuantitas Goods Receipt.');
            }

            foreach ($pending as $row) {
                $match = ThreeWayMatchAllocation::query()->create([
                    'purchase_invoice_item_id' => $row['invoice_item']->id,
                    'purchase_order_item_id' => $row['po_item']->id,
                    'goods_receipt_item_id' => $row['receipt_item']->id,
                    'matched_qty' => $row['qty'], 'matched_amount' => $row['amount'],
                    'variance_qty' => '0.000000', 'variance_amount' => $row['variance_amount'],
                    'result_status' => $row['result_status'],
                ]);
                if ($row['result_status'] === 'exception') {
                    MatchDispute::query()->create([
                        'purchase_invoice_id' => $invoice->id, 'match_allocation_id' => $match->id,
                        'reason_code' => 'UNIT_PRICE_VARIANCE',
                        'variance_detail' => ['invoice_unit_price' => $row['invoice_item']->unit_price, 'po_unit_price' => $row['po_item']->unit_price, 'variance_amount' => $row['variance_amount']],
                        'status' => 'open',
                    ]);
                }
            }
            foreach ($allocatedByPoItem as $poItemId => $allocated) {
                $poItem = PurchaseOrderItem::query()->lockForUpdate()->findOrFail($poItemId);
                $poItem->update(['qty_invoiced' => DecimalAmount::addQuantities((string) $poItem->qty_invoiced, $allocated)]);
            }
            $invoice->update(['matching_status' => $hasException ? 'exception' : 'matched']);
            OutboxMessage::query()->create([
                'event_id' => (string) Str::uuid(), 'event_type' => 'PurchaseInvoiceMatched',
                'aggregate_type' => 'purchase_invoice', 'aggregate_id' => (string) $invoice->id,
                'payload' => ['purchase_invoice_id' => $invoice->id, 'matching_status' => $invoice->matching_status],
                'occurred_at' => now(), 'available_at' => now(),
            ]);
            return $invoice->load(['items.product:id,code,name', 'items.unit:id,code,name', 'disputes']);
        }, 3);

        return $this->success(['purchase_invoice' => $result]);
    }

    private function success(mixed $data, int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $data, 'meta' => ['timestamp' => now()->toISOString()]], $status);
    }
}
