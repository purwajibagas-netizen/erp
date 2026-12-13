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
use Illuminate\Support\Facades\DB;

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

    public function salesOutstanding(Request $request): JsonResponse
    {
        Gate::authorize('finance.receipts-payments.view');
        $data = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = SalesInvoice::query()->with(['customer:id,name', 'branch:id,code,name', 'currency:id,code'])
            ->where('status', 'posted')
            ->select('sales_invoices.*')
            ->selectSub(
                DB::table('customer_receipt_allocations')
                    ->join('customer_receipts', 'customer_receipts.id', '=', 'customer_receipt_allocations.customer_receipt_id')
                    ->whereColumn('customer_receipt_allocations.sales_invoice_id', 'sales_invoices.id')
                    ->where('customer_receipts.status', 'posted')
                    ->selectRaw('COALESCE(SUM(customer_receipt_allocations.allocated_amount), 0)'),
                'allocated_amount'
            );

        if (!$request->user()->isSuperAdmin()) {
            $query->whereIn('branch_id', $request->user()->branchAccess()->select('branches.id'));
        }
        if (!empty($data['branch_id'])) {
            $this->assertBranchAccess($request, (int) $data['branch_id']);
            $query->where('branch_id', $data['branch_id']);
        }
        if (!empty($data['customer_id'])) $query->where('customer_id', $data['customer_id']);
        if (!empty($data['date_from'])) $query->whereDate('invoice_date', '>=', $data['date_from']);
        if (!empty($data['date_to'])) $query->whereDate('invoice_date', '<=', $data['date_to']);

        $query->whereRaw('sales_invoices.grand_total > (SELECT COALESCE(SUM(cra.allocated_amount), 0) FROM customer_receipt_allocations cra INNER JOIN customer_receipts cr ON cr.id = cra.customer_receipt_id WHERE cra.sales_invoice_id = sales_invoices.id AND cr.status = ?)', ['posted']);
        $rows = $query->orderBy('due_date')->orderBy('id')->paginate($data['per_page'] ?? 25);
        $rows->getCollection()->transform(function (SalesInvoice $invoice): SalesInvoice {
            $invoice->setAttribute('outstanding_amount', bcsub((string) $invoice->grand_total, (string) $invoice->allocated_amount, 4));
            return $invoice;
        });

        return $this->success($rows->items(), meta: [
            'current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(),
            'per_page' => $rows->perPage(), 'total' => $rows->total(),
        ]);
    }

    public function purchaseOutstanding(Request $request): JsonResponse
    {
        Gate::authorize('finance.receipts-payments.view');
        $data = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = PurchaseInvoice::query()->with(['supplier:id,name', 'branch:id,code,name', 'currency:id,code'])
            ->where('status', 'posted')
            ->select('purchase_invoices.*')
            ->selectSub(
                DB::table('supplier_payment_allocations')
                    ->join('supplier_payments', 'supplier_payments.id', '=', 'supplier_payment_allocations.supplier_payment_id')
                    ->whereColumn('supplier_payment_allocations.purchase_invoice_id', 'purchase_invoices.id')
                    ->where('supplier_payments.status', 'posted')
                    ->selectRaw('COALESCE(SUM(supplier_payment_allocations.allocated_amount), 0)'),
                'allocated_amount'
            );

        if (!$request->user()->isSuperAdmin()) {
            $query->whereIn('branch_id', $request->user()->branchAccess()->select('branches.id'));
        }
        if (!empty($data['branch_id'])) {
            $this->assertBranchAccess($request, (int) $data['branch_id']);
            $query->where('branch_id', $data['branch_id']);
        }
        if (!empty($data['supplier_id'])) $query->where('supplier_id', $data['supplier_id']);
        if (!empty($data['date_from'])) $query->whereDate('invoice_date', '>=', $data['date_from']);
        if (!empty($data['date_to'])) $query->whereDate('invoice_date', '<=', $data['date_to']);

        $query->whereRaw('purchase_invoices.grand_total > (SELECT COALESCE(SUM(spa.allocated_amount), 0) FROM supplier_payment_allocations spa INNER JOIN supplier_payments sp ON sp.id = spa.supplier_payment_id WHERE spa.purchase_invoice_id = purchase_invoices.id AND sp.status = ?)', ['posted']);
        $rows = $query->orderBy('due_date')->orderBy('id')->paginate($data['per_page'] ?? 25);
        $rows->getCollection()->transform(function (PurchaseInvoice $invoice): PurchaseInvoice {
            $invoice->setAttribute('outstanding_amount', bcsub((string) $invoice->grand_total, (string) $invoice->allocated_amount, 4));
            return $invoice;
        });

        return $this->success($rows->items(), meta: [
            'current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(),
            'per_page' => $rows->perPage(), 'total' => $rows->total(),
        ]);
    }

    private function assertBranchAccess(Request $request, int $branchId): void
    {
        abort_unless($request->user()->isSuperAdmin() || $request->user()->canAccessBranch($branchId), 403);
    }

    private function success(mixed $data, int $status = 200, array $meta = []): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $data, 'meta' => array_merge(['timestamp' => now()->toISOString()], $meta)], $status);
    }
}
