<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\OutboxMessage;
use App\Models\PurchaseRequest;
use App\Models\Rfq;
use App\Models\Supplier;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class RfqController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('purchasing.rfqs.view');
        $query = Rfq::query()->with([
            'branch:id,code,name',
            'purchaseRequest:id,document_no,status',
            'items.product:id,code,name',
            'items.unit:id,code,name',
            'suppliers.supplier:id,code,name',
        ]);
        if (! $request->user()->isSuperAdmin()) {
            $query->whereIn('branch_id', $request->user()->branchAccess()->select('branches.id'));
        }

        return $this->success($query->latest('id')->paginate(50));
    }

    public function show(Request $request, Rfq $rfq): JsonResponse
    {
        Gate::authorize('purchasing.rfqs.view');
        abort_unless($request->user()->isSuperAdmin() || $request->user()->canAccessBranch((int) $rfq->branch_id), 403);

        return $this->success(['rfq' => $rfq->load([
            'branch:id,code,name',
            'purchaseRequest:id,document_no,status',
            'items.purchaseRequestItem:id,purchase_request_id,line_no',
            'items.product:id,code,name',
            'items.unit:id,code,name',
            'suppliers.supplier:id,code,name',
        ])]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('purchasing.rfqs.manage');
        $data = $request->validate([
            'purchase_request_id' => ['required', 'integer', 'exists:purchase_requests,id'],
            'rfq_date' => ['required', 'date'],
            'closing_date' => ['required', 'date', 'after_or_equal:rfq_date'],
            'supplier_ids' => ['required', 'array', 'min:1', 'max:200'],
            'supplier_ids.*' => ['required', 'integer', 'distinct', 'exists:suppliers,id'],
        ]);

        $rfq = DB::transaction(function () use ($data, $request): Rfq {
            $purchaseRequest = PurchaseRequest::query()->with('items')->lockForUpdate()->findOrFail($data['purchase_request_id']);
            abort_unless(
                $request->user()->isSuperAdmin() || $request->user()->canAccessBranch((int) $purchaseRequest->branch_id),
                403
            );
            abort_unless($purchaseRequest->status === 'approved', 409, 'Purchase Request harus berstatus approved sebelum dibuatkan RFQ.');

            $suppliers = Supplier::query()->whereIn('id', $data['supplier_ids'])->where('is_active', true)->get();
            abort_unless($suppliers->count() === count($data['supplier_ids']), 422, 'Seluruh supplier harus aktif.');

            $header = Rfq::query()->create([
                'document_no' => 'RFQ-' . now()->format('Ymd') . '-' . Str::upper(Str::random(8)),
                'branch_id' => $purchaseRequest->branch_id,
                'purchase_request_id' => $purchaseRequest->id,
                'rfq_date' => $data['rfq_date'],
                'closing_date' => $data['closing_date'],
                'status' => 'draft',
                'created_by' => $request->user()->id,
            ]);

            foreach ($purchaseRequest->items as $index => $sourceItem) {
                $header->items()->create([
                    'purchase_request_item_id' => $sourceItem->id,
                    'line_no' => $index + 1,
                    'product_id' => $sourceItem->product_id,
                    'qty' => $sourceItem->qty,
                    'unit_id' => $sourceItem->unit_id,
                ]);
            }

            foreach ($suppliers as $supplier) {
                $header->suppliers()->create([
                    'supplier_id' => $supplier->id,
                    'invitation_status' => 'pending',
                ]);
            }

            OutboxMessage::query()->create([
                'event_id' => (string) Str::uuid(),
                'event_type' => 'RfqDraftCreated',
                'aggregate_type' => 'rfq',
                'aggregate_id' => (string) $header->id,
                'payload' => [
                    'rfq_id' => $header->id,
                    'document_no' => $header->document_no,
                    'purchase_request_id' => $purchaseRequest->id,
                    'branch_id' => $header->branch_id,
                    'created_by' => $request->user()->id,
                ],
                'occurred_at' => now(),
                'available_at' => now(),
            ]);

            return $header->load([
                'branch:id,code,name',
                'purchaseRequest:id,document_no,status',
                'items.product:id,code,name',
                'items.unit:id,code,name',
                'suppliers.supplier:id,code,name',
            ]);
        }, 3);

        return $this->success(['rfq' => $rfq], 201);
    }


    public function issue(Request $request, Rfq $rfq): JsonResponse
    {
        Gate::authorize('purchasing.rfqs.manage');
        abort_unless($request->user()->isSuperAdmin() || $request->user()->canAccessBranch((int) $rfq->branch_id), 403);

        $issued = DB::transaction(function () use ($rfq): Rfq {
            $document = Rfq::query()->lockForUpdate()->findOrFail($rfq->id);
            abort_unless($document->status === 'draft', 409, 'Hanya RFQ draft yang dapat diterbitkan.');
            abort_if($document->closing_date->lt(today()), 422, 'Batas akhir penawaran sudah lewat.');
            abort_if(! $document->items()->exists(), 422, 'RFQ harus memiliki item.');
            abort_if(! $document->suppliers()->exists(), 422, 'RFQ harus memiliki supplier.');

            $document->update(['status' => 'issued']);
            $document->suppliers()->where('invitation_status', 'pending')->update(['invitation_status' => 'invited']);

            OutboxMessage::query()->create([
                'event_id' => (string) Str::uuid(),
                'event_type' => 'RfqIssued',
                'aggregate_type' => 'rfq',
                'aggregate_id' => (string) $document->id,
                'payload' => ['rfq_id' => $document->id, 'document_no' => $document->document_no],
                'occurred_at' => now(),
                'available_at' => now(),
            ]);

            return $document->load(['branch:id,code,name', 'purchaseRequest:id,document_no,status', 'items.product:id,code,name', 'items.unit:id,code,name', 'suppliers.supplier:id,code,name']);
        }, 3);

        return $this->success(['rfq' => $issued]);
    }

    private function success(mixed $data, int $status = 200): JsonResponse
    {
        $meta = ['timestamp' => now()->toISOString()];
        if ($data instanceof LengthAwarePaginator) {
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
