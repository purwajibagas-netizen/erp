<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseInvoiceItem;
use App\Services\Purchasing\PurchaseInvoiceMatchingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PurchaseInvoiceMatchingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('purchasing.invoices.view');

        $filters = $request->validate([
            'status' => ['sometimes', 'string', 'max:24'],
            'supplier_id' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $query = PurchaseInvoice::query()
            ->with([
                'branch:id,code,name',
                'supplier:id,code,name',
                'currency:id,code',
                'items.product:id,code,name',
                'items.unit:id,code,name',
                'items.unit:id,code,name',
                'items.matchAllocations.purchaseOrderItem.purchaseOrder:id,document_no',
                'items.matchAllocations.goodsReceiptItem.goodsReceipt:id,document_no,status',
                'matchDisputes',
            ]);

        if (! $request->user()->isSuperAdmin()) {
            $query->whereIn('branch_id', $request->user()->branchAccess()->select('branches.id'));
        }

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (isset($filters['supplier_id'])) {
            $query->where('supplier_id', $filters['supplier_id']);
        }

        $rows = $query->orderByDesc('invoice_date')->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 25);

        return response()->json([
            'success' => true,
            'data' => $rows->items(),
            'meta' => [
                'pagination' => [
                    'current_page' => $rows->currentPage(),
                    'per_page' => $rows->perPage(),
                    'last_page' => $rows->lastPage(),
                    'total' => $rows->total(),
                ],
                'timestamp' => now()->toISOString(),
            ],
        ]);
    }

    public function show(Request $request, PurchaseInvoice $purchaseInvoice): JsonResponse
    {
        Gate::authorize('purchasing.invoices.view');
        $this->assertBranchAccess($request, $purchaseInvoice);

        return response()->json([
            'success' => true,
            'data' => $purchaseInvoice->load([
                'branch:id,code,name',
                'supplier:id,code,name',
                'currency:id,code',
                'items.product:id,code,name',
                'items.matchAllocations.purchaseOrderItem.purchaseOrder:id,document_no',
                'items.matchAllocations.goodsReceiptItem.goodsReceipt:id,document_no,status',
                'matchDisputes.allocation',
            ]),
            'meta' => ['timestamp' => now()->toISOString()],
        ]);
    }

    public function allocate(Request $request, PurchaseInvoice $purchaseInvoice, PurchaseInvoiceMatchingService $matching): JsonResponse
    {
        Gate::authorize('purchasing.invoices.manage');
        $this->assertBranchAccess($request, $purchaseInvoice);

        $data = $request->validate([
            'purchase_invoice_item_id' => ['required', 'integer', 'exists:purchase_invoice_items,id'],
            'purchase_order_item_id' => ['required', 'integer', 'exists:purchase_order_items,id'],
            'goods_receipt_item_id' => ['required', 'integer', 'exists:goods_receipt_items,id'],
            'matched_qty' => ['required', 'string', 'regex:/^\d{1,14}(?:\.\d{1,6})?$/'],
            'matched_amount' => ['required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,4})?$/'],
        ]);

        $invoiceItem = PurchaseInvoiceItem::query()->findOrFail($data['purchase_invoice_item_id']);
        if ((int) $invoiceItem->purchase_invoice_id !== (int) $purchaseInvoice->id) {
            throw ValidationException::withMessages([
                'purchase_invoice_item_id' => 'Baris item bukan milik Purchase Invoice yang dipilih.',
            ]);
        }

        $allocation = $matching->allocate(
            (int) $invoiceItem->id,
            (int) $data['purchase_order_item_id'],
            (int) $data['goods_receipt_item_id'],
            $data['matched_qty'],
            $data['matched_amount'],
        );

        return response()->json([
            'success' => true,
            'data' => $allocation->load([
                'invoiceItem',
                'purchaseOrderItem.purchaseOrder',
                'goodsReceiptItem.goodsReceipt',
            ]),
            'meta' => ['timestamp' => now()->toISOString()],
        ], 201);
    }

    public function openDispute(Request $request, PurchaseInvoice $purchaseInvoice, PurchaseInvoiceMatchingService $matching): JsonResponse
    {
        Gate::authorize('purchasing.invoices.manage');
        $this->assertBranchAccess($request, $purchaseInvoice);

        $data = $request->validate([
            'match_allocation_id' => ['nullable', 'integer', 'exists:three_way_match_allocations,id'],
            'reason_code' => ['required', 'string', 'max:64'],
            'variance_detail' => ['nullable', 'array'],
        ]);

        $dispute = $matching->openDispute(
            (int) $purchaseInvoice->id,
            isset($data['match_allocation_id']) ? (int) $data['match_allocation_id'] : null,
            $data['reason_code'],
            $data['variance_detail'] ?? null,
        );

        return response()->json([
            'success' => true,
            'data' => $dispute->load('allocation'),
            'meta' => ['timestamp' => now()->toISOString()],
        ], 201);
    }

    private function assertBranchAccess(Request $request, PurchaseInvoice $invoice): void
    {
        abort_unless(
            $request->user()->isSuperAdmin()
            || $request->user()->canAccessBranch((int) $invoice->branch_id),
            403
        );
    }
}
