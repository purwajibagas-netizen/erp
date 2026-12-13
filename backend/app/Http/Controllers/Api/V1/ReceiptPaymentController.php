<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CashBankAccount;
use App\Models\Customer;
use App\Models\CustomerReceipt;
use App\Models\PaymentMethod;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ReceiptPaymentController extends Controller
{
    public function paymentMethods(): JsonResponse
    {
        Gate::authorize('finance.receipts-payments.view');
        return $this->success(PaymentMethod::query()->where('is_active', true)->orderBy('name')->get());
    }

    public function storePaymentMethod(Request $request): JsonResponse
    {
        Gate::authorize('finance.receipts-payments.manage');
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50', 'unique:payment_methods,code'],
            'name' => ['required', 'string', 'max:120'],
            'method_type' => ['required', 'string', 'max:40'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        return $this->success(PaymentMethod::query()->create($data), status: 201);
    }

    public function receipts(): JsonResponse
    {
        Gate::authorize('finance.receipts-payments.view');
        $query = CustomerReceipt::query()->with(['branch:id,code,name', 'customer:id,code,name', 'paymentMethod:id,code,name', 'cashBankAccount:id,code,name', 'currency:id,code']);
        if (!request()->user()->isSuperAdmin()) {
            $query->whereIn('branch_id', request()->user()->branchAccess()->select('branches.id'));
        }
        $rows = $query->orderByDesc('receipt_date')->orderByDesc('id')->paginate($this->perPage());
        return $this->success($rows->items(), $this->pagination($rows));
    }

    public function storeReceipt(Request $request): JsonResponse
    {
        Gate::authorize('finance.receipts-payments.manage');
        $data = $request->validate([
            'document_no' => ['required', 'string', 'max:64', 'unique:customer_receipts,document_no'],
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'receipt_date' => ['required', 'date_format:Y-m-d'],
            'payment_method_id' => ['required', 'integer', 'exists:payment_methods,id'],
            'cash_bank_account_id' => ['required', 'integer', 'exists:cash_bank_accounts,id'],
            'currency_id' => ['required', 'integer', 'exists:currencies,id'],
            'exchange_rate' => ['prohibited'],
            'amount' => ['required', 'string', 'regex:/^\\d{1,16}(?:\\.\\d{1,4})?$/', 'not_regex:/^0+(?:\\.0{1,4})?$/'],
            'reference_no' => ['nullable', 'string', 'max:120'],
        ]);
        $receipt = DB::transaction(function () use ($data, $request): CustomerReceipt {
            abort_unless($request->user()->canAccessBranch((int) $data['branch_id']), 403);
            $customer = Customer::query()->findOrFail($data['customer_id']);
            $method = PaymentMethod::query()->findOrFail($data['payment_method_id']);
            $account = CashBankAccount::query()->lockForUpdate()->findOrFail($data['cash_bank_account_id']);
            abort_unless($customer->is_active && $method->is_active && $account->is_active, 422, 'Customer, payment method, dan akun kas/bank harus aktif.');
            abort_unless((int) $account->currency_id === (int) $data['currency_id'], 422, 'Mata uang receipt harus sama dengan mata uang akun kas/bank.');
            abort_unless($account->currency?->code === 'IDR', 422, 'Receipt non-IDR ditahan sampai kebijakan kurs disahkan.');
            abort_unless($account->branch_id === null || (int) $account->branch_id === (int) $data['branch_id'], 422, 'Akun kas/bank tidak berada pada cabang receipt.');
            return CustomerReceipt::query()->create($data + ['status' => 'draft']);
        });
        return $this->success($receipt->load(['branch', 'customer', 'paymentMethod', 'cashBankAccount', 'currency']), status: 201);
    }

    public function payments(): JsonResponse
    {
        Gate::authorize('finance.receipts-payments.view');
        $query = SupplierPayment::query()->with(['branch:id,code,name', 'supplier:id,code,name', 'paymentMethod:id,code,name', 'cashBankAccount:id,code,name', 'currency:id,code']);
        if (!request()->user()->isSuperAdmin()) {
            $query->whereIn('branch_id', request()->user()->branchAccess()->select('branches.id'));
        }
        $rows = $query->orderByDesc('payment_date')->orderByDesc('id')->paginate($this->perPage());
        return $this->success($rows->items(), $this->pagination($rows));
    }

    public function storePayment(Request $request): JsonResponse
    {
        Gate::authorize('finance.receipts-payments.manage');
        $data = $request->validate([
            'document_no' => ['required', 'string', 'max:64', 'unique:supplier_payments,document_no'],
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'payment_date' => ['required', 'date_format:Y-m-d'],
            'payment_method_id' => ['required', 'integer', 'exists:payment_methods,id'],
            'cash_bank_account_id' => ['required', 'integer', 'exists:cash_bank_accounts,id'],
            'currency_id' => ['required', 'integer', 'exists:currencies,id'],
            'exchange_rate' => ['prohibited'],
            'amount' => ['required', 'string', 'regex:/^\\d{1,16}(?:\\.\\d{1,4})?$/', 'not_regex:/^0+(?:\\.0{1,4})?$/'],
            'reference_no' => ['nullable', 'string', 'max:120'],
        ]);
        $payment = DB::transaction(function () use ($data, $request): SupplierPayment {
            abort_unless($request->user()->canAccessBranch((int) $data['branch_id']), 403);
            $supplier = Supplier::query()->findOrFail($data['supplier_id']);
            $method = PaymentMethod::query()->findOrFail($data['payment_method_id']);
            $account = CashBankAccount::query()->lockForUpdate()->findOrFail($data['cash_bank_account_id']);
            abort_unless($supplier->is_active && $method->is_active && $account->is_active, 422, 'Supplier, payment method, dan akun kas/bank harus aktif.');
            abort_unless((int) $account->currency_id === (int) $data['currency_id'], 422, 'Mata uang payment harus sama dengan mata uang akun kas/bank.');
            abort_unless($account->currency?->code === 'IDR', 422, 'Payment non-IDR ditahan sampai kebijakan kurs disahkan.');
            abort_unless($account->branch_id === null || (int) $account->branch_id === (int) $data['branch_id'], 422, 'Akun kas/bank tidak berada pada cabang payment.');
            return SupplierPayment::query()->create($data + ['status' => 'draft']);
        });
        return $this->success($payment->load(['branch', 'supplier', 'paymentMethod', 'cashBankAccount', 'currency']), status: 201);
    }

    private function perPage(): int
    {
        return min(max((int) request('per_page', 25), 1), 100);
    }

    private function pagination($rows): array
    {
        return ['current_page' => $rows->currentPage(), 'per_page' => $rows->perPage(), 'last_page' => $rows->lastPage(), 'total' => $rows->total()];
    }

    private function success(mixed $data, array $pagination = [], int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $data, 'meta' => array_filter([
            'pagination' => $pagination ?: null, 'timestamp' => now()->toISOString(),
        ])], $status);
    }
}
