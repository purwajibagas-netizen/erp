<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\OutboxMessage;
use App\Models\Rfq;
use App\Models\RfqSupplier;
use App\Models\SupplierQuotation;
use App\Support\DecimalAmount;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class SupplierQuotationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('purchasing.quotations.view');
        $query = SupplierQuotation::query()->with([
            'rfq:id,document_no,branch_id',
            'supplier:id,code,name',
            'currency:id,code,name,symbol',
            'items.rfqItem:id,rfq_id,line_no,product_id,qty,unit_id',
            'items.rfqItem.product:id,code,name',
        ]);
        if (! $request->user()->isSuperAdmin()) {
            $query->whereHas('rfq', fn ($q) => $q->whereIn('branch_id', $request->user()->branchAccess()->select('branches.id')));
        }

        return $this->success($query->latest('id')->paginate(50));
    }

    public function show(Request $request, SupplierQuotation $supplierQuotation): JsonResponse
    {
        Gate::authorize('purchasing.quotations.view');
        $this->authorizeBranch($request, $supplierQuotation->rfq()->firstOrFail());

        return $this->success(['quotation' => $supplierQuotation->load([
            'rfq:id,document_no,branch_id,status',
            'supplier:id,code,name',
            'currency:id,code,name,symbol',
            'items.rfqItem.product:id,code,name',
            'items.rfqItem.unit:id,code,name',
        ])]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('purchasing.quotations.manage');
        $data = $request->validate([
            'rfq_id' => ['required', 'integer', 'exists:rfqs,id'],
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'currency_id' => ['required', 'integer', 'exists:currencies,id'],
            'quotation_date' => ['required', 'date'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:quotation_date'],
            'lead_time_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'supplier_reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.rfq_item_id' => ['required', 'integer', 'distinct', 'exists:rfq_items,id'],
            'items.*.unit_price' => ['required', 'numeric', 'gte:0', 'decimal:0,4'],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
        ]);

        $quotation = DB::transaction(function () use ($data, $request): SupplierQuotation {
            $rfq = Rfq::query()->lockForUpdate()->findOrFail($data['rfq_id']);
            $this->authorizeBranch($request, $rfq);
            abort_unless($rfq->status === 'issued', 409, 'Supplier Quotation hanya dapat dicatat untuk RFQ yang sudah diterbitkan.');
            abort_if($rfq->closing_date->lt(today()), 409, 'Periode RFQ sudah berakhir.');

            $rfqSupplier = RfqSupplier::query()
                ->where('rfq_id', $rfq->id)
                ->where('supplier_id', $data['supplier_id'])
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless(in_array($rfqSupplier->invitation_status, ['invited', 'responded'], true), 409, 'Supplier belum diundang pada RFQ ini.');

            abort_if(SupplierQuotation::query()->where('rfq_id', $rfq->id)->where('supplier_id', $data['supplier_id'])->exists(), 409, 'Supplier sudah memiliki quotation untuk RFQ ini.');

            $currency = Currency::query()->where('is_active', true)->findOrFail($data['currency_id']);
            $rate = $currency->code === 'IDR'
                ? '1.00000000'
                : DB::table('exchange_rates')
                    ->where('from_currency_id', $currency->id)
                    ->where('to_currency_id', function ($query): void {
                        $query->select('id')->from('currencies')->where('code', 'IDR')->limit(1);
                    })
                    ->whereDate('effective_date', '<=', $data['quotation_date'])
                    ->orderByDesc('effective_date')
                    ->value('rate');
            abort_if($rate === null, 422, 'Kurs mata uang ke IDR belum tersedia pada tanggal quotation.');

            $rfqItems = $rfq->items()->lockForUpdate()->get()->keyBy('id');
            abort_unless(count($data['items']) === $rfqItems->count(), 422, 'Quotation harus mencakup seluruh item RFQ.');
            $header = SupplierQuotation::query()->create([
                'document_no' => 'SQ-' . now()->format('Ymd') . '-' . Str::upper(Str::random(8)),
                'rfq_id' => $rfq->id,
                'rfq_supplier_id' => $rfqSupplier->id,
                'supplier_id' => $data['supplier_id'],
                'currency_id' => $currency->id,
                'exchange_rate' => $rate,
                'quotation_date' => $data['quotation_date'],
                'valid_until' => $data['valid_until'] ?? null,
                'lead_time_days' => $data['lead_time_days'] ?? null,
                'supplier_reference' => $data['supplier_reference'] ?? null,
                'status' => 'draft',
                'recorded_by' => $request->user()->id,
                'notes' => $data['notes'] ?? null,
            ]);

            $subtotal = '0.0000';
            $baseSubtotal = '0.0000';
            foreach ($data['items'] as $index => $line) {
                $rfqItem = $rfqItems->get((int) $line['rfq_item_id']);
                abort_unless($rfqItem, 422, 'Item quotation tidak termasuk dalam RFQ terpilih.');
                $qty = (string) $rfqItem->getRawOriginal('qty');
                $lineTotal = DecimalAmount::lineTotal($qty, (string) $line['unit_price']);
                $baseUnitPrice = DecimalAmount::convertAmount((string) $line['unit_price'], (string) $rate);
                $baseLineTotal = DecimalAmount::convertAmount($lineTotal, (string) $rate);
                $header->items()->create([
                    'rfq_item_id' => $rfqItem->id,
                    'line_no' => $index + 1,
                    'qty' => $qty,
                    'unit_price' => $line['unit_price'],
                    'line_total' => $lineTotal,
                    'base_unit_price' => $baseUnitPrice,
                    'base_line_total' => $baseLineTotal,
                    'notes' => $line['notes'] ?? null,
                ]);
                $subtotal = DecimalAmount::add($subtotal, $lineTotal);
                $baseSubtotal = DecimalAmount::add($baseSubtotal, $baseLineTotal);
            }
            $header->update(['subtotal' => $subtotal, 'base_subtotal' => $baseSubtotal]);

            OutboxMessage::query()->create([
                'event_id' => (string) Str::uuid(),
                'event_type' => 'SupplierQuotationDraftRecorded',
                'aggregate_type' => 'supplier_quotation',
                'aggregate_id' => (string) $header->id,
                'payload' => [
                    'supplier_quotation_id' => $header->id,
                    'rfq_id' => $rfq->id,
                    'supplier_id' => $header->supplier_id,
                    'currency_code' => $currency->code,
                    'exchange_rate' => $rate,
                    'base_subtotal' => $baseSubtotal,
                ],
                'occurred_at' => now(),
                'available_at' => now(),
            ]);

            return $header->load(['rfq:id,document_no', 'supplier:id,code,name', 'currency:id,code,name,symbol', 'items.rfqItem.product:id,code,name']);
        }, 3);

        return $this->success(['quotation' => $quotation], 201);
    }

    public function submit(Request $request, SupplierQuotation $supplierQuotation): JsonResponse
    {
        Gate::authorize('purchasing.quotations.manage');
        $this->authorizeBranch($request, $supplierQuotation->rfq()->firstOrFail());

        $submitted = DB::transaction(function () use ($supplierQuotation): SupplierQuotation {
            $document = SupplierQuotation::query()->lockForUpdate()->findOrFail($supplierQuotation->id);
            abort_unless($document->status === 'draft', 409, 'Hanya quotation draft yang dapat disubmit.');
            abort_if($document->valid_until && $document->valid_until->lt(today()), 422, 'Masa berlaku quotation sudah lewat.');
            abort_if(! $document->items()->exists(), 422, 'Quotation harus memiliki item.');
            $document->update(['status' => 'submitted', 'submitted_at' => now()]);
            $document->rfqSupplier()->update(['invitation_status' => 'responded']);
            OutboxMessage::query()->create([
                'event_id' => (string) Str::uuid(),
                'event_type' => 'SupplierQuotationSubmitted',
                'aggregate_type' => 'supplier_quotation',
                'aggregate_id' => (string) $document->id,
                'payload' => ['supplier_quotation_id' => $document->id, 'rfq_id' => $document->rfq_id, 'supplier_id' => $document->supplier_id],
                'occurred_at' => now(),
                'available_at' => now(),
            ]);

            return $document->load(['rfq:id,document_no', 'supplier:id,code,name', 'currency:id,code,name,symbol', 'items.rfqItem.product:id,code,name']);
        }, 3);

        return $this->success(['quotation' => $submitted]);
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
