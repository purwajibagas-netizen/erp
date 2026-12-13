<?php

namespace Tests\Feature;

use App\Models\CashBankAccount;
use App\Models\ChartOfAccount;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\CustomerReceipt;
use App\Models\SalesInvoice;
use App\Models\PurchaseInvoice;
use App\Models\SupplierPayment;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierGroup;
use App\Models\User;
use App\Services\Finance\PaymentAllocationService;
use Illuminate\Validation\ValidationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReceiptPaymentApiTest extends TestCase
{
    use RefreshDatabase;

    private function actor(): User
    {
        $user = User::create(['name' => 'Finance Operator', 'email' => 'finance-operator@example.test', 'password' => 'StrongPassword!123']);
        $role = Role::create(['code' => 'FINANCE-OP', 'name' => 'Finance Operator']);
        foreach (['finance.receipts-payments.view', 'finance.receipts-payments.manage'] as $code) {
            $permission = Permission::create(['code' => $code, 'name' => $code, 'module' => 'finance']);
            $role->permissions()->attach($permission);
        }
        $user->roles()->attach($role, ['assigned_at' => now()]);
        return $user;
    }

    public function test_allocation_service_rejects_malformed_decimal_before_loading_records(): void
    {
        $this->expectException(ValidationException::class);

        app(PaymentAllocationService::class)->allocateCustomerReceipt(999999, 999999, '1e3');
    }

    public function test_customer_receipt_and_supplier_payment_draft_can_be_created(): void
    {
        $user = $this->actor();
        $branch = \App\Models\Branch::query()->create(['code' => 'FIN-01', 'name' => 'Finance Branch']);
        $user->branchAccess()->attach($branch, ['assigned_at' => now()]);
        $currency = Currency::query()->create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 2]);
        $customerGroup = CustomerGroup::query()->create(['code' => 'CG', 'name' => 'Customer']);
        $supplierGroup = SupplierGroup::query()->create(['code' => 'SG', 'name' => 'Supplier']);
        $customer = Customer::query()->create(['code' => 'C-01', 'name' => 'Customer A', 'customer_group_id' => $customerGroup->id]);
        $supplier = Supplier::query()->create(['code' => 'S-01', 'name' => 'Supplier A', 'supplier_group_id' => $supplierGroup->id]);
        $gl = ChartOfAccount::query()->create(['account_code' => '1000', 'account_name' => 'Cash', 'account_type' => 'asset', 'normal_balance' => 'debit']);
        $account = CashBankAccount::query()->create(['branch_id' => $branch->id, 'code' => 'CASH-01', 'name' => 'Cash', 'account_type' => 'cash', 'currency_id' => $currency->id, 'gl_account_id' => $gl->id]);
        $method = PaymentMethod::query()->create(['code' => 'TRANSFER', 'name' => 'Bank Transfer', 'method_type' => 'bank']);
        $this->actingAs($user, 'web');

        $this->postJson('/api/v1/finance/customer-receipts', [
            'document_no' => 'CR-0001', 'branch_id' => $branch->id, 'customer_id' => $customer->id,
            'receipt_date' => '2027-01-10', 'payment_method_id' => $method->id, 'cash_bank_account_id' => $account->id,
            'currency_id' => $currency->id, 'amount' => '150.0000',
        '])->assertCreated()->assertJsonPath('data.status', 'draft');
        $this->assertDatabaseHas('customer_receipts', ['document_no' => 'CR-0001', 'status' => 'draft', 'exchange_rate' => null]);

        $salesInvoice = SalesInvoice::query()->create([
            'document_no' => 'SI-ALLOC-01', 'branch_id' => $branch->id, 'customer_id' => $customer->id,
            'invoice_date' => '2027-01-09', 'due_date' => '2027-02-09', 'currency_id' => $currency->id,
            'exchange_rate' => '1.00000000', 'status' => 'posted', 'grand_total' => '100.0000',
        ]);
        $this->postJson('/api/v1/finance/customer-receipts/'.CustomerReceipt::query()->where('document_no', 'CR-0001')->value('id').'/allocations', [
            'sales_invoice_id' => $salesInvoice->id, 'allocated_amount' => '10.0000',
        ])->assertUnprocessable();
        CustomerReceipt::query()->where('document_no', 'CR-0001')->update(['status' => 'posted']);
        $this->postJson('/api/v1/finance/customer-receipts/'.CustomerReceipt::query()->where('document_no', 'CR-0001')->value('id').'/allocations', [
            'sales_invoice_id' => $salesInvoice->id, 'allocated_amount' => '80.0000',
        ])->assertCreated()->assertJsonPath('data.allocated_amount', '80.0000');
        $this->getJson('/api/v1/finance/ar/outstanding')
            ->assertOk()
            ->assertJsonPath('data.0.document_no', 'SI-ALLOC-01')
            ->assertJsonPath('data.0.allocated_amount', '80.0000')
            ->assertJsonPath('data.0.outstanding_amount', '20.0000');
        $this->postJson('/api/v1/finance/customer-receipts/'.CustomerReceipt::query()->where('document_no', 'CR-0001')->value('id').'/allocations', [
            'sales_invoice_id' => $salesInvoice->id, 'allocated_amount' => '30.0000',
        ])->assertUnprocessable();


        $this->postJson('/api/v1/finance/supplier-payments', [
            'document_no' => 'SP-0001', 'branch_id' => $branch->id, 'supplier_id' => $supplier->id,
            'payment_date' => '2027-01-11', 'payment_method_id' => $method->id, 'cash_bank_account_id' => $account->id,
            'currency_id' => $currency->id, 'amount' => '75.0000',
        ])->assertCreated()->assertJsonPath('data.status', 'draft');

        $purchaseInvoice = PurchaseInvoice::query()->create([
            'document_no' => 'PI-ALLOC-01', 'branch_id' => $branch->id, 'supplier_id' => $supplier->id,
            'supplier_invoice_no' => 'SUP-INV-01', 'invoice_date' => '2027-01-10', 'due_date' => '2027-02-10',
            'currency_id' => $currency->id, 'exchange_rate' => '1.00000000', 'status' => 'posted',
            'grand_total' => '60.0000', 'matching_status' => 'matched',
        ]);
        $this->postJson('/api/v1/finance/supplier-payments/'.SupplierPayment::query()->where('document_no', 'SP-0001')->value('id').'/allocations', [
            'purchase_invoice_id' => $purchaseInvoice->id, 'allocated_amount' => '10.0000',
        ])->assertUnprocessable();
        SupplierPayment::query()->where('document_no', 'SP-0001')->update(['status' => 'posted']);
        $this->postJson('/api/v1/finance/supplier-payments/'.SupplierPayment::query()->where('document_no', 'SP-0001')->value('id').'/allocations', [
            'purchase_invoice_id' => $purchaseInvoice->id, 'allocated_amount' => '50.0000',
        ])->assertCreated()->assertJsonPath('data.allocated_amount', '50.0000');
        $this->getJson('/api/v1/finance/ap/outstanding')
            ->assertOk()
            ->assertJsonPath('data.0.document_no', 'PI-ALLOC-01')
            ->assertJsonPath('data.0.allocated_amount', '50.0000')
            ->assertJsonPath('data.0.outstanding_amount', '10.0000');
        $this->postJson('/api/v1/finance/supplier-payments/'.SupplierPayment::query()->where('document_no', 'SP-0001')->value('id').'/allocations', [
            'purchase_invoice_id' => $purchaseInvoice->id, 'allocated_amount' => '1.0000',
        ])->assertUnprocessable();

        $this->getJson('/api/v1/finance/customer-receipts')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/finance/supplier-payments')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_receipt_rejects_account_currency_mismatch(): void
    {
        $user = $this->actor();
        $branch = \App\Models\Branch::query()->create(['code' => 'FIN-02', 'name' => 'Finance Branch 2']);
        $user->branchAccess()->attach($branch, ['assigned_at' => now()]);
        $currency = Currency::query()->create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 2]);
        $otherCurrency = Currency::query()->create(['code' => 'USD', 'name' => 'US Dollar', 'decimal_places' => 2]);
        $group = CustomerGroup::query()->create(['code' => 'CG2', 'name' => 'Customer']);
        $customer = Customer::query()->create(['code' => 'C-02', 'name' => 'Customer B', 'customer_group_id' => $group->id]);
        $gl = ChartOfAccount::query()->create(['account_code' => '1001', 'account_name' => 'Cash', 'account_type' => 'asset', 'normal_balance' => 'debit']);
        $account = CashBankAccount::query()->create(['branch_id' => $branch->id, 'code' => 'CASH-02', 'name' => 'Cash', 'account_type' => 'cash', 'currency_id' => $currency->id, 'gl_account_id' => $gl->id]);
        $method = PaymentMethod::query()->create(['code' => 'CASH', 'name' => 'Cash', 'method_type' => 'cash']);
        $this->actingAs($user, 'web')->postJson('/api/v1/finance/customer-receipts', [
            'document_no' => 'CR-0002', 'branch_id' => $branch->id, 'customer_id' => $customer->id,
            'receipt_date' => '2027-01-10', 'payment_method_id' => $method->id, 'cash_bank_account_id' => $account->id,
            'currency_id' => $otherCurrency->id, 'amount' => '10.0000',
        ])->assertUnprocessable();
    }

    public function test_receipt_payment_endpoints_require_permissions(): void
    {
        $user = User::create(['name' => 'No finance access', 'email' => 'no-finance@example.test', 'password' => 'StrongPassword!123']);
        $this->actingAs($user, 'web')->getJson('/api/v1/finance/customer-receipts')->assertForbidden();
    }
    public function test_receipt_and_payment_reject_client_exchange_rates_and_non_idr_accounts(): void
    {
        $user = $this->actor();
        $branch = \App\Models\Branch::query()->create(['code' => 'FIN-FX', 'name' => 'Finance FX Branch']);
        $user->branchAccess()->attach($branch, ['assigned_at' => now()]);
        $idr = Currency::query()->create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 2]);
        $usd = Currency::query()->create(['code' => 'USD', 'name' => 'US Dollar', 'decimal_places' => 2]);
        $customerGroup = CustomerGroup::query()->create(['code' => 'CG-FX', 'name' => 'Customer FX']);
        $supplierGroup = SupplierGroup::query()->create(['code' => 'SG-FX', 'name' => 'Supplier FX']);
        $customer = Customer::query()->create(['code' => 'C-FX', 'name' => 'Customer FX', 'customer_group_id' => $customerGroup->id]);
        $supplier = Supplier::query()->create(['code' => 'S-FX', 'name' => 'Supplier FX', 'supplier_group_id' => $supplierGroup->id]);
        $gl = ChartOfAccount::query()->create(['account_code' => '1002', 'account_name' => 'Cash FX', 'account_type' => 'asset', 'normal_balance' => 'debit']);
        $idrAccount = CashBankAccount::query()->create(['branch_id' => $branch->id, 'code' => 'CASH-FX-IDR', 'name' => 'Cash IDR', 'account_type' => 'cash', 'currency_id' => $idr->id, 'gl_account_id' => $gl->id]);
        $usdAccount = CashBankAccount::query()->create(['branch_id' => $branch->id, 'code' => 'CASH-FX-USD', 'name' => 'Cash USD', 'account_type' => 'cash', 'currency_id' => $usd->id, 'gl_account_id' => $gl->id]);
        $method = PaymentMethod::query()->create(['code' => 'FX-TRANSFER', 'name' => 'Transfer FX', 'method_type' => 'bank']);
        $this->actingAs($user, 'web');

        $this->postJson('/api/v1/finance/customer-receipts', [
            'document_no' => 'CR-FX-RATE', 'branch_id' => $branch->id, 'customer_id' => $customer->id,
            'receipt_date' => '2027-01-10', 'payment_method_id' => $method->id, 'cash_bank_account_id' => $idrAccount->id,
            'currency_id' => $idr->id, 'exchange_rate' => '1.25000000', 'amount' => '10.0000',
        ])->assertUnprocessable();

        $this->postJson('/api/v1/finance/supplier-payments', [
            'document_no' => 'SP-FX-RATE', 'branch_id' => $branch->id, 'supplier_id' => $supplier->id,
            'payment_date' => '2027-01-10', 'payment_method_id' => $method->id, 'cash_bank_account_id' => $idrAccount->id,
            'currency_id' => $idr->id, 'exchange_rate' => '1.25000000', 'amount' => '10.0000',
        ])->assertUnprocessable();

        $this->postJson('/api/v1/finance/customer-receipts', [
            'document_no' => 'CR-FX-USD', 'branch_id' => $branch->id, 'customer_id' => $customer->id,
            'receipt_date' => '2027-01-10', 'payment_method_id' => $method->id, 'cash_bank_account_id' => $usdAccount->id,
            'currency_id' => $usd->id, 'amount' => '10.0000',
        ])->assertUnprocessable();

        $this->postJson('/api/v1/finance/supplier-payments', [
            'document_no' => 'SP-FX-USD', 'branch_id' => $branch->id, 'supplier_id' => $supplier->id,
            'payment_date' => '2027-01-10', 'payment_method_id' => $method->id, 'cash_bank_account_id' => $usdAccount->id,
            'currency_id' => $usd->id, 'amount' => '10.0000',
        ])->assertUnprocessable();

        $this->postJson('/api/v1/finance/customer-receipts', [
            'document_no' => 'CR-INVALID-PRECISION', 'branch_id' => $branch->id, 'customer_id' => $customer->id,
            'receipt_date' => '2027-01-10', 'payment_method_id' => $method->id, 'cash_bank_account_id' => $idrAccount->id,
            'currency_id' => $idr->id, 'amount' => '1.00000',
        ])->assertUnprocessable();

        $this->postJson('/api/v1/finance/supplier-payments', [
            'document_no' => 'SP-SCIENTIFIC-AMOUNT', 'branch_id' => $branch->id, 'supplier_id' => $supplier->id,
            'payment_date' => '2027-01-10', 'payment_method_id' => $method->id, 'cash_bank_account_id' => $idrAccount->id,
            'currency_id' => $idr->id, 'amount' => '1e3',
        ])->assertUnprocessable();

        $this->postJson('/api/v1/finance/customer-receipts', [
            'document_no' => 'CR-ZERO-AMOUNT', 'branch_id' => $branch->id, 'customer_id' => $customer->id,
            'receipt_date' => '2027-01-10', 'payment_method_id' => $method->id, 'cash_bank_account_id' => $idrAccount->id,
            'currency_id' => $idr->id, 'amount' => '0.0000',
        ])->assertUnprocessable();

        $this->assertDatabaseMissing('customer_receipts', ['document_no' => 'CR-FX-RATE']);
        $this->assertDatabaseMissing('supplier_payments', ['document_no' => 'SP-FX-RATE']);
        $this->assertDatabaseMissing('customer_receipts', ['document_no' => 'CR-FX-USD']);
        $this->assertDatabaseMissing('supplier_payments', ['document_no' => 'SP-FX-USD']);
    }

}
