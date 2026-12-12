<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CustomerReceipt;
use App\Models\PurchaseInvoice;
use App\Models\SalesInvoice;
use App\Models\SupplierPayment;
use App\Services\Finance\PaymentAllocationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PaymentAllocationController extends Controller
{
    public function customerReceiptAllocations(Request $request, CustomerReceipt $customerReceipt): JsonResponse
    {
        Gate::authorize('finance.receipts-payments.view');
        $this->assertBranchAccess($request, (int) $customerReceipt->branch_id);
        return $this->success($customerReceipt->load('allocations.invoice:id,document_no,grand_total,status')->allocations);
    }

    public function allocateCustomerReceipt(Request $request, CustomerReceipt $customerReceipt, PaymentAllocationService $service): JsonResponse
    {
        Gate::authorize('finance.receipts-payments.manage');
        $this->assertBranchAccess($request, (int) $customerReceipt->branch_id);
        $data = $request->validate([
            'sales_invoice_id' => ['required', 'integer', 'exists:sales_invoices,id'],
            'allocated_amount' => ['required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,4})?$/'],
        ]);
        $invoice = SalesInvoice::query()->findOrFail($data['sales_invoice_id']);
        $this->assertBranchAccess($request, (int) $invoice->branch_id);
        $allocation = $service->allocateCustomerReceipt($customerReceipt->id, $invoice->id, $data['allocated_amount']);
        return $this->success($allocation->load('invoice'), status: 201);
    }

    public function supplierPaymentAllocations(Request $request, SupplierPayment $supplierPayment): JsonResponse
    {
        Gate::authorize('finance.receipts-payments.view');
        $this->assertBranchAccess($request, (int) $supplierPayment->branch_id);
        return $this->success($supplierPayment->load('allocations.invoice:id,document_no,grand_total,status')->allocations);
    }

    public function allocateSupplierPayment(Request $request, SupplierPayment $supplierPayment, PaymentAllocationService $service): JsonResponse
    {
        Gate::authorize('finance.receipts-payments.manage');
        $this->assertBranchAccess($request, (int) $supplierPayment->branch_id);
        $data = $request->validate([
            'purchase_invoice_id' => ['required', 'integer', 'exists:purchase_invoices,id'],
            'allocated_amount' => ['required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,4})?$/'],
        ]);
        $invoice = PurchaseInvoice::query()->findOrFail($data['purchase_invoice_id']);
        $this->assertBranchAccess($request, (int) $invoice->branch_id);
        $allocation = $service->allocateSupplierPayment($supplierPayment->id, $invoice->id, $data['allocated_amount']);
        return $this->success($allocation->load('invoice'), status: 201);
    }

    private function assertBranchAccess(Request $request, int $branchId): void
    {
        abort_unless($request->user()->isSuperAdmin() || $request->user()->canAccessBranch($branchId), 403);
    }

    private function success(mixed $data, int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $data, 'meta' => ['timestamp' => now()->toISOString()]], $status);
    }
}
