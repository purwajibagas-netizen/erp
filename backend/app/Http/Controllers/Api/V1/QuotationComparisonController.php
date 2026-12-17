<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\OutboxMessage;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\QuotationComparison;
use App\Models\QuotationComparisonOffer;
use App\Models\QuotationComparisonPurchaseOrder;
use App\Models\Rfq;
use App\Models\SupplierQuotation;
use App\Models\Unit;
use App\Models\Warehouse;
use App\Services\DocumentNumberService;
use App\Support\DecimalAmount;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class QuotationComparisonController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('purchasing.comparisons.view');
        $query = QuotationComparison::query()->with([
            'rfq:id,document_no,branch_id,status',
            'creator:id,name',
            'lines.rfqItem.product:id,code,name',
            'lines.rfqItem.unit:id,code,name',
            'lines.offers.supplier:id,code,name',
            'lines.awardedQuotationItem',
            'purchaseOrderLinks.purchaseOrder:id,document_no,status,supplier_id',
        ]);
        if (! $request->user()->isSuperAdmin()) {
            $query->whereHas('rfq', fn ($q) => $q->whereIn('branch_id', $request->user()->branchAccess()->select('branches.id')));
        }

        return $this->success($query->latest('id')->paginate(50));
    }

    public function show(Request $request, QuotationComparison $comparison): JsonResponse
    {
        Gate::authorize('purchasing.comparisons.view');
        $this->authorizeBranch($request, $comparison->rfq()->firstOrFail());

        return $this->success(['comparison' => $comparison->load($this->detailRelations())]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('purchasing.comparisons.manage');
        $data = $request->validate([
            'rfq_id' => ['required', 'integer', 'exists:rfqs,id'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $comparison = DB::transaction(function () use ($data, $request): QuotationComparison {
            $rfq = Rfq::query()->lockForUpdate()->findOrFail($data['rfq_id']);
            $this->authorizeBranch($request, $rfq);
            abort_unless(in_array($rfq->status, ['issued', 'closed'], true), 409, 'Perbandingan hanya dapat dibuat untuk RFQ yang sudah diterbitkan atau ditutup.');
            abort_if(QuotationComparison::query()->where('rfq_id', $rfq->id)->exists(), 409, 'Quotation Comparison untuk RFQ ini sudah tersedia.');

            $quotations = SupplierQuotation::query()
                ->with(['currency:id,code', 'items'])
                ->where('rfq_id', $rfq->id)
                ->where('status', 'submitted')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            abort_if($quotations->isEmpty(), 422, 'Belum ada Supplier Quotation yang disubmit.');

            $rfqItems = $rfq->items()->get();
            abort_if($rfqItems->isEmpty(), 422, 'RFQ tidak memiliki item.');
            $comparison = QuotationComparison::query()->create([
                'document_no' => 'QC-'.now()->format('Ymd').'-'.Str::upper(Str::random(8)),
                'rfq_id' => $rfq->id,
                'status' => 'draft',
                'notes' => $data['notes'] ?? null,
                'created_by' => $request->user()->id,
            ]);

            foreach ($rfqItems as $index => $rfqItem) {
                $line = $comparison->lines()->create([
                    'rfq_item_id' => $rfqItem->id,
                    'line_no' => $index + 1,
                ]);
                foreach ($quotations as $quotation) {
                    $quoteItem = $quotation->items->firstWhere('rfq_item_id', $rfqItem->id);
                    if (! $quoteItem) {
                        continue;
                    }
                    QuotationComparisonOffer::query()->create([
                        'quotation_comparison_line_id' => $line->id,
                        'supplier_quotation_item_id' => $quoteItem->id,
                        'supplier_quotation_id' => $quotation->id,
                        'supplier_id' => $quotation->supplier_id,
                        'currency_code' => $quotation->currency->code,
                        'exchange_rate' => $quotation->exchange_rate,
                        'unit_price' => $quoteItem->unit_price,
                        'line_total' => $quoteItem->line_total,
                        'base_unit_price' => $quoteItem->base_unit_price,
                        'base_line_total' => $quoteItem->base_line_total,
                        'lead_time_days' => $quotation->lead_time_days,
                        'valid_until' => $quotation->valid_until,
                    ]);
                }
            }

            OutboxMessage::query()->create([
                'event_id' => (string) Str::uuid(),
                'event_type' => 'QuotationComparisonCreated',
                'aggregate_type' => 'quotation_comparison',
                'aggregate_id' => (string) $comparison->id,
                'payload' => [
                    'quotation_comparison_id' => $comparison->id,
                    'rfq_id' => $rfq->id,
                    'submitted_quotation_count' => $quotations->count(),
                    'line_count' => $rfqItems->count(),
                ],
                'occurred_at' => now(),
                'available_at' => now(),
            ]);

            return $comparison->load($this->detailRelations());
        }, 3);

        return $this->success(['comparison' => $comparison], 201);
    }

    public function award(Request $request, QuotationComparison $comparison): JsonResponse
    {
        Gate::authorize('purchasing.comparisons.manage');
        $this->authorizeBranch($request, $comparison->rfq()->firstOrFail());
        $data = $request->validate([
            'awards' => ['required', 'array', 'min:1', 'max:500'],
            'awards.*.rfq_item_id' => ['required', 'integer', 'distinct', 'exists:rfq_items,id'],
            'awards.*.supplier_quotation_item_id' => ['required', 'integer', 'distinct', 'exists:supplier_quotation_items,id'],
        ]);

        $awarded = DB::transaction(function () use ($comparison, $data, $request): QuotationComparison {
            $document = QuotationComparison::query()->lockForUpdate()->findOrFail($comparison->id);
            abort_unless($document->status === 'draft', 409, 'Comparison yang sudah diputuskan tidak dapat diubah.');
            $lines = $document->lines()->with('offers')->get()->keyBy('rfq_item_id');
            abort_unless(count($data['awards']) === $lines->count(), 422, 'Pilih tepat satu penawaran untuk setiap item RFQ.');

            foreach ($data['awards'] as $award) {
                $line = $lines->get((int) $award['rfq_item_id']);
                abort_unless($line, 422, 'Item tidak termasuk dalam Comparison ini.');
                $offer = $line->offers->firstWhere('supplier_quotation_item_id', (int) $award['supplier_quotation_item_id']);
                abort_unless($offer, 422, 'Penawaran tidak tersedia untuk item RFQ tersebut.');
                abort_if($offer->valid_until && $offer->valid_until->lt(today()), 422, 'Penawaran yang dipilih sudah kedaluwarsa.');
                $line->update(['awarded_quotation_item_id' => $offer->supplier_quotation_item_id]);
            }

            $document->update([
                'status' => 'awarded',
                'awarded_at' => now(),
                'awarded_by' => $request->user()->id,
            ]);
            OutboxMessage::query()->create([
                'event_id' => (string) Str::uuid(),
                'event_type' => 'QuotationComparisonAwarded',
                'aggregate_type' => 'quotation_comparison',
                'aggregate_id' => (string) $document->id,
                'payload' => [
                    'quotation_comparison_id' => $document->id,
                    'rfq_id' => $document->rfq_id,
                    'awards' => collect($data['awards'])->map(fn ($item) => [
                        'rfq_item_id' => (int) $item['rfq_item_id'],
                        'supplier_quotation_item_id' => (int) $item['supplier_quotation_item_id'],
                    ])->values()->all(),
                ],
                'occurred_at' => now(),
                'available_at' => now(),
            ]);

            return $document->load($this->detailRelations());
        }, 3);

        return $this->success(['comparison' => $awarded]);
    }

    public function createPurchaseOrders(Request $request, QuotationComparison $comparison): JsonResponse
    {
        Gate::authorize('purchasing.comparisons.manage');

        $orders = DB::transaction(function () use ($request, $comparison): array {
            $document = QuotationComparison::query()->lockForUpdate()->with([
                'rfq.purchaseRequest',
                'lines.rfqItem.purchaseRequestItem',
                'lines.awardedQuotationItem.quotation.currency',
                'lines.awardedQuotationItem.quotation.supplier',
            ])->findOrFail($comparison->id);

            $rfq = $document->rfq;
            $this->authorizeBranch($request, $rfq);
            abort_unless($document->status === 'awarded', 409, 'Purchase Order hanya dapat dibuat dari Comparison yang sudah diputuskan.');
            $lines = $document->lines;
            abort_if($lines->isEmpty() || $lines->contains(fn ($line) => ! $line->awarded_quotation_item_id || ! $line->awardedQuotationItem), 422, 'Seluruh item RFQ harus memiliki penawaran terpilih.');

            $purchaseRequest = $rfq->purchaseRequest;
            abort_unless($purchaseRequest && $purchaseRequest->status === 'approved', 409, 'Purchase Request sumber harus berstatus approved.');
            $branch = Branch::query()->whereKey($rfq->branch_id)->lockForUpdate()->firstOrFail();
            abort_unless($branch->is_active, 422, 'Cabang RFQ harus aktif untuk membuat Purchase Order.');
            $warehouse = Warehouse::query()->whereKey($purchaseRequest->warehouse_id)
                ->where('branch_id', $rfq->branch_id)->where('is_active', true)->firstOrFail();
            abort_unless($request->user()->canAccessWarehouse((int) $warehouse->id), 403);

            $grouped = $lines->groupBy(fn ($line) => (int) $line->awardedQuotationItem->quotation->supplier_id);
            $created = [];

            foreach ($grouped as $supplierId => $supplierLines) {
                abort_if(QuotationComparisonPurchaseOrder::query()
                    ->where('quotation_comparison_id', $document->id)
                    ->where('supplier_id', $supplierId)->exists(), 409, 'Purchase Order untuk supplier pada Comparison ini sudah pernah dibuat.');

                $quotation = $supplierLines->first()->awardedQuotationItem->quotation;
                abort_unless($quotation->status === 'submitted' && (int) $quotation->rfq_id === (int) $rfq->id, 409, 'Supplier Quotation terpilih tidak lagi valid.');
                abort_if($quotation->valid_until && $quotation->valid_until->lt(today()), 422, 'Supplier Quotation terpilih sudah kedaluwarsa.');
                abort_unless($quotation->currency && $quotation->currency->is_active, 422, 'Mata uang Supplier Quotation tidak aktif.');
                abort_unless(preg_match('/[1-9]/', (string) $quotation->getRawOriginal('exchange_rate')) === 1, 422, 'Kurs Supplier Quotation harus lebih besar dari nol.');
                $supplier = $quotation->supplier;
                abort_unless($supplier && $supplier->is_active, 422, 'Supplier terpilih tidak aktif.');

                $subtotal = '0.0000';
                $poLines = [];
                foreach ($supplierLines as $comparisonLine) {
                    $rfqItem = $comparisonLine->rfqItem;
                    $quoteItem = $comparisonLine->awardedQuotationItem;
                    abort_unless((int) $quoteItem->supplier_quotation_id === (int) $quotation->id && (int) $quoteItem->rfq_item_id === (int) $rfqItem->id, 422, 'Relasi item quotation tidak konsisten.');
                    $sourceItem = $rfqItem->purchaseRequestItem;
                    abort_unless(
                        $sourceItem
                        && (int) $sourceItem->purchase_request_id === (int) $purchaseRequest->id
                        && (int) $sourceItem->product_id === (int) $rfqItem->product_id
                        && (int) $sourceItem->unit_id === (int) $rfqItem->unit_id
                        && (string) $sourceItem->getRawOriginal('qty') === (string) $rfqItem->getRawOriginal('qty'),
                        422,
                        'Item RFQ tidak konsisten dengan Purchase Request sumber.'
                    );

                    $product = Product::query()->with('baseUnit:id,unit_type')->lockForUpdate()->findOrFail($rfqItem->product_id);
                    abort_unless($product->is_active && $product->is_purchasable, 422, 'Produk RFQ harus aktif dan dapat dibeli.');
                    $unit = Unit::query()->lockForUpdate()->findOrFail($rfqItem->unit_id);
                    abort_unless($unit->is_active && $product->baseUnit && $unit->unit_type === $product->baseUnit->unit_type, 422, 'Satuan RFQ harus aktif dan sesuai dengan jenis satuan dasar produk.');

                    $qty = (string) $rfqItem->getRawOriginal('qty');
                    $unitPrice = (string) $quoteItem->getRawOriginal('unit_price');
                    $lineTotal = DecimalAmount::lineTotal($qty, $unitPrice);
                    $subtotal = DecimalAmount::add($subtotal, $lineTotal);
                    $poLines[] = [
                        'line_no' => count($poLines) + 1,
                        'product_id' => $rfqItem->product_id,
                        'variant_id' => null,
                        'qty_ordered' => $qty,
                        'unit_id' => $rfqItem->unit_id,
                        'unit_price' => $unitPrice,
                        'discount_rate' => '0.0000',
                        'line_total' => $lineTotal,
                    ];
                }

                $orderDate = today();
                $expectedDate = $purchaseRequest->required_date && $purchaseRequest->required_date->gt($orderDate)
                    ? $purchaseRequest->required_date : $orderDate;
                try {
                    $documentNo = app(DocumentNumberService::class)->next('purchase_order', (int) $rfq->branch_id, Carbon::parse($orderDate));
                } catch (\RuntimeException|\InvalidArgumentException $exception) {
                    Log::warning('Purchase order numbering fallback while converting quotation award.', [
                        'quotation_comparison_id' => $document->id, 'supplier_id' => $supplierId, 'reason' => $exception->getMessage(),
                    ]);
                    $documentNo = 'PO-DRAFT-'.Str::uuid();
                }

                $purchaseOrder = PurchaseOrder::query()->create([
                    'document_no' => $documentNo,
                    'branch_id' => $rfq->branch_id,
                    'warehouse_id' => $warehouse->id,
                    'supplier_id' => $supplier->id,
                    'order_date' => $orderDate,
                    'expected_date' => $expectedDate,
                    'currency_id' => $quotation->currency_id,
                    'exchange_rate' => $quotation->getRawOriginal('exchange_rate'),
                    'status' => 'draft',
                    'subtotal' => $subtotal,
                    'tax_total' => '0.0000',
                    'grand_total' => $subtotal,
                    'created_by' => $request->user()->id,
                ]);
                foreach ($poLines as $poLine) {
                    $purchaseOrder->items()->create($poLine);
                }

                QuotationComparisonPurchaseOrder::query()->create([
                    'quotation_comparison_id' => $document->id,
                    'supplier_id' => $supplierId,
                    'purchase_order_id' => $purchaseOrder->id,
                ]);
                OutboxMessage::query()->create([
                    'event_id' => (string) Str::uuid(),
                    'event_type' => 'PurchaseOrderDraftCreatedFromQuotationAward',
                    'aggregate_type' => 'purchase_order',
                    'aggregate_id' => (string) $purchaseOrder->id,
                    'payload' => [
                        'purchase_order_id' => $purchaseOrder->id, 'quotation_comparison_id' => $document->id,
                        'supplier_quotation_id' => $quotation->id, 'supplier_id' => $supplierId,
                        'branch_id' => $rfq->branch_id, 'warehouse_id' => $warehouse->id,
                        'currency_id' => $quotation->currency_id, 'exchange_rate' => $quotation->getRawOriginal('exchange_rate'),
                    ],
                    'occurred_at' => now(), 'available_at' => now(),
                ]);
                $created[] = $purchaseOrder->load(['supplier:id,code,name', 'branch:id,code,name', 'warehouse:id,code,name', 'currency:id,code', 'items.product:id,code,name', 'items.unit:id,code,name']);
            }

            return $created;
        }, 3);

        return $this->success(['purchase_orders' => $orders], 201);
    }

    private function detailRelations(): array
    {
        return [
            'rfq:id,document_no,branch_id,status,purchase_request_id',
            'creator:id,name',
            'awarder:id,name',
            'lines.rfqItem.product:id,code,name',
            'lines.rfqItem.unit:id,code,name',
            'lines.rfqItem.product:id,code,name',
            'lines.rfqItem.unit:id,code,name',
            'lines.offers.supplier:id,code,name',
            'lines.awardedQuotationItem',
            'lines.offers.quotation:id,document_no,status,currency_id',
            'lines.awardedQuotationItem',
            'purchaseOrderLinks.purchaseOrder:id,document_no,status,supplier_id',
        ];
    }

    private function authorizeBranch(Request $request, Rfq $rfq): void
    {
        abort_unless($request->user()->isSuperAdmin() || $request->user()->canAccessBranch((int) $rfq->branch_id), 403);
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
