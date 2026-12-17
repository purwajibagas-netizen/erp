<?php

namespace Tests\Feature;

use App\Models\ApOpenItem;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\CompanyProfile;
use App\Models\Currency;
use App\Models\DocumentSequence;
use App\Models\FinancialPeriod;
use App\Models\FinancialYear;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Permission;
use App\Models\PurchaseInvoice;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class SupplierPaymentApiTest extends TestCase
{
    use RefreshDatabase;

    private function fixtures(): array
    {
        $user = User::query()->create(['name' => 'AP Payment Operator', 'email' => 'ap-payment@example.test', 'password' => 'StrongPassword!123']);
        $role = Role::query()->create(['code' => 'AP_PAYMENT_OPERATOR', 'name' => 'AP Payment Operator']);
        foreach (['accounting.payments.post', 'accounting.payments.reverse', 'accounting.payments.view', 'accounting.ap.view', 'accounting.bank-reconciliation.view', 'accounting.bank-reconciliation.import', 'accounting.bank-reconciliation.match', 'accounting.bank-reconciliation.close'] as $code) {
            $permission = Permission::query()->create(['code' => $code, 'name' => $code, 'module' => 'accounting']);
            $role->permissions()->attach($permission);
        }
        $user->roles()->attach($role, ['assigned_at' => now()]);

        $branch = Branch::query()->create(['code' => 'PAY', 'name' => 'Payment Branch']);
        $user->branchAccess()->attach($branch);
        $currency = Currency::query()->create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 2, 'is_active' => true]);
        CompanyProfile::query()->create(['legal_name' => 'Payment Test Company', 'base_currency_id' => $currency->id]);
        $supplierGroup = SupplierGroup::query()->create(['code' => 'PAY-GROUP', 'name' => 'Payment Supplier Group']);
        $supplier = Supplier::query()->create(['code' => 'PAY-SUP', 'name' => 'Payment Supplier', 'supplier_group_id' => $supplierGroup->id]);
        $apAccount = ChartOfAccount::query()->create(['account_code' => '2100', 'account_name' => 'Accounts Payable', 'account_type' => 'LIABILITY', 'normal_balance' => 'CREDIT', 'is_active' => true]);
        $bankAccount = ChartOfAccount::query()->create(['account_code' => '1100', 'account_name' => 'Bank', 'account_type' => 'ASSET', 'normal_balance' => 'DEBIT', 'cash_bank_type' => 'BANK', 'is_active' => true]);
        $year = FinancialYear::query()->create(['name' => 'FY-2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'status' => 'open']);
        $period = FinancialPeriod::query()->create(['financial_year_id' => $year->id, 'period_code' => '2026-12', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'status' => 'open']);
        foreach (['supplier_payment', 'journal_entry'] as $type) {
            DocumentSequence::query()->create([
                'document_type' => $type, 'branch_id' => $branch->id, 'financial_year_id' => $year->id,
                'prefix' => strtoupper($type), 'period_format' => 'none', 'reset_policy' => 'year',
                'next_number' => 1, 'padding' => 5, 'is_active' => true,
            ]);
        }
        $invoice = PurchaseInvoice::query()->create([
            'document_no' => 'PINV-PAY-001', 'branch_id' => $branch->id, 'supplier_id' => $supplier->id,
            'supplier_invoice_no' => 'SUP-PAY-001', 'invoice_date' => '2026-12-10', 'due_date' => '2026-12-31',
            'currency_id' => $currency->id, 'exchange_rate' => '1.00000000', 'status' => 'posted',
            'matching_status' => 'matched', 'subtotal' => '100.0000', 'tax_total' => '0.0000',
            'grand_total' => '100.0000', 'posted_at' => now(), 'created_by' => $user->id,
        ]);
        $inventoryAccount = ChartOfAccount::query()->create(['account_code' => '1300', 'account_name' => 'Inventory', 'account_type' => 'ASSET', 'normal_balance' => 'DEBIT', 'is_active' => true]);
        $invoiceJournal = JournalEntry::query()->create([
            'journal_no' => 'JRN-PINV-001', 'branch_id' => $branch->id, 'period_id' => $period->id,
            'journal_date' => '2026-12-10', 'description' => 'Purchase Invoice posting', 'currency_id' => $currency->id,
            'exchange_rate' => '1.00000000', 'status' => 'posted', 'source_type' => 'purchase_invoice',
            'source_id' => $invoice->id, 'posted_at' => now(), 'created_by' => $user->id, 'updated_by' => $user->id,
        ]);
        JournalLine::query()->create([
            'journal_entry_id' => $invoiceJournal->id, 'line_no' => 1, 'account_id' => $inventoryAccount->id,
            'branch_id' => $branch->id, 'currency_id' => $currency->id, 'foreign_debit' => '100.0000',
            'foreign_credit' => '0.0000', 'base_debit' => '100.0000', 'base_credit' => '0.0000',
            'description' => 'Inventory', 'created_by' => $user->id, 'updated_by' => $user->id,
        ]);
        JournalLine::query()->create([
            'journal_entry_id' => $invoiceJournal->id, 'line_no' => 2, 'account_id' => $apAccount->id,
            'branch_id' => $branch->id, 'currency_id' => $currency->id, 'foreign_debit' => '0.0000',
            'foreign_credit' => '100.0000', 'base_debit' => '0.0000', 'base_credit' => '100.0000',
            'description' => 'Accounts Payable', 'supplier_id' => $supplier->id, 'created_by' => $user->id, 'updated_by' => $user->id,
        ]);        $openItem = ApOpenItem::query()->create([
            'purchase_invoice_id' => $invoice->id, 'supplier_id' => $supplier->id, 'branch_id' => $branch->id,
            'currency_id' => $currency->id, 'ap_account_id' => $apAccount->id, 'invoice_date' => '2026-12-10',
            'due_date' => '2026-12-31', 'original_amount' => '100.0000', 'outstanding_amount' => '100.0000', 'status' => 'open',
        ]);

        return compact('user', 'branch', 'currency', 'supplier', 'apAccount', 'bankAccount', 'year', 'period', 'invoice', 'openItem');
    }

    public function test_supplier_payment_allocation_reconciles_to_gl_and_reversal_restores_ap_balance(): void
    {
        $f = $this->fixtures();
        $payment = $this->actingAs($f['user'], 'web')->withHeader('Idempotency-Key', 'supplier-payment-full-cycle')
            ->postJson('/api/v1/accounting/supplier-payments', [
                'supplier_id' => $f['supplier']->id,
                'branch_id' => $f['branch']->id,
                'payment_date' => '2026-12-16',
                'bank_account_id' => $f['bankAccount']->id,
                'amount' => '100.0000',
                'payment_method' => 'bank_transfer',
                'reference_no' => 'BANK-REF-001',
                'allocations' => [['ap_open_item_id' => $f['openItem']->id, 'allocated_amount' => '100.0000']],
            ])->assertCreated()->assertJsonPath('data.status', 'posted')->assertJsonPath('data.amount', '100.0000');

        $paymentId = $payment->json('data.id');
        $this->assertDatabaseHas('ap_open_items', ['id' => $f['openItem']->id, 'outstanding_amount' => '0.0000', 'status' => 'paid']);
        $this->assertDatabaseHas('journal_entries', ['id' => $payment->json('data.journal_entry_id'), 'source_type' => 'supplier_payment', 'status' => 'posted']);
        $this->getJson('/api/v1/accounting/ap/reconciliation')->assertOk()
            ->assertJsonPath('data.is_reconciled', true)
            ->assertJsonPath('data.rows.0.subledger_balance', fn ($value) => (float) $value === 0.0);

        $this->withHeader('Idempotency-Key', 'supplier-payment-full-cycle-reversal')
            ->postJson("/api/v1/accounting/supplier-payments/{$paymentId}/reverse", [
                'reversal_date' => '2026-12-16', 'reason' => 'Supplier payment reversed for test',
            ])->assertCreated()->assertJsonPath('data.payment.id', $paymentId);

        $this->assertDatabaseHas('ap_open_items', ['id' => $f['openItem']->id, 'outstanding_amount' => '100.0000', 'status' => 'open']);
        $this->getJson('/api/v1/accounting/ap/reconciliation')->assertOk()
            ->assertJsonPath('data.is_reconciled', true)
            ->assertJsonPath('data.rows.0.subledger_balance', fn ($value) => (float) $value === 100.0)
            ->assertJsonPath('data.rows.0.ledger_balance', fn ($value) => (float) $value === 100.0);
        $this->assertDatabaseHas('journal_entries', ['source_type' => 'supplier_payment_reversal', 'status' => 'posted']);
        $this->withHeader('Idempotency-Key', 'supplier-payment-full-cycle-reversal-again')
            ->postJson("/api/v1/accounting/supplier-payments/{$paymentId}/reverse", [
                'reversal_date' => '2026-12-16', 'reason' => 'Duplicate reversal must fail',
            ])->assertUnprocessable();

    }


    public function test_partial_payment_allocates_across_two_invoices_then_settles_both(): void
    {
        $f = $this->fixtures();
        $inventory = ChartOfAccount::query()->create(['account_code' => '1301', 'account_name' => 'Inventory Second', 'account_type' => 'ASSET', 'normal_balance' => 'DEBIT', 'is_active' => true]);
        $invoice = PurchaseInvoice::query()->create([
            'document_no' => 'PINV-PAY-002', 'branch_id' => $f['branch']->id, 'supplier_id' => $f['supplier']->id,
            'supplier_invoice_no' => 'SUP-PAY-002', 'invoice_date' => '2026-12-11', 'due_date' => '2026-12-31',
            'currency_id' => $f['currency']->id, 'exchange_rate' => '1.00000000', 'status' => 'posted',
            'matching_status' => 'matched', 'subtotal' => '100.0000', 'tax_total' => '0.0000',
            'grand_total' => '100.0000', 'posted_at' => now(), 'created_by' => $f['user']->id,
        ]);
        $journal = JournalEntry::query()->create([
            'journal_no' => 'JRN-PINV-002', 'branch_id' => $f['branch']->id, 'period_id' => $f['period']->id,
            'journal_date' => '2026-12-11', 'description' => 'Second invoice posting', 'currency_id' => $f['currency']->id,
            'exchange_rate' => '1.00000000', 'status' => 'posted', 'source_type' => 'purchase_invoice',
            'source_id' => $invoice->id, 'posted_at' => now(), 'created_by' => $f['user']->id, 'updated_by' => $f['user']->id,
        ]);
        foreach ([[$inventory->id, '100.0000', '0.0000'], [$f['apAccount']->id, '0.0000', '100.0000']] as $i => $amounts) {
            JournalLine::query()->create([
                'journal_entry_id' => $journal->id, 'line_no' => $i + 1, 'account_id' => $amounts[0],
                'branch_id' => $f['branch']->id, 'currency_id' => $f['currency']->id,
                'foreign_debit' => $amounts[1], 'foreign_credit' => $amounts[2],
                'base_debit' => $amounts[1], 'base_credit' => $amounts[2],
                'description' => 'Second invoice posting', 'supplier_id' => $i === 1 ? $f['supplier']->id : null,
                'created_by' => $f['user']->id, 'updated_by' => $f['user']->id,
            ]);
        }
        $second = ApOpenItem::query()->create([
            'purchase_invoice_id' => $invoice->id, 'supplier_id' => $f['supplier']->id, 'branch_id' => $f['branch']->id,
            'currency_id' => $f['currency']->id, 'ap_account_id' => $f['apAccount']->id, 'invoice_date' => '2026-12-11',
            'due_date' => '2026-12-31', 'original_amount' => '100.0000', 'outstanding_amount' => '100.0000', 'status' => 'open',
        ]);

        $this->actingAs($f['user'], 'web')->withHeader('Idempotency-Key', 'supplier-payment-multi-partial')
            ->postJson('/api/v1/accounting/supplier-payments', [
                'supplier_id' => $f['supplier']->id, 'branch_id' => $f['branch']->id, 'payment_date' => '2026-12-16',
                'bank_account_id' => $f['bankAccount']->id, 'amount' => '60.0000',
                'allocations' => [
                    ['ap_open_item_id' => $f['openItem']->id, 'allocated_amount' => '40.0000'],
                    ['ap_open_item_id' => $second->id, 'allocated_amount' => '20.0000'],
                ],
            ])->assertCreated()->assertJsonPath('data.amount', '60.0000');

        $this->assertDatabaseHas('ap_open_items', ['id' => $f['openItem']->id, 'outstanding_amount' => '60.0000', 'status' => 'open']);
        $this->assertDatabaseHas('ap_open_items', ['id' => $second->id, 'outstanding_amount' => '80.0000', 'status' => 'open']);
        $this->getJson('/api/v1/accounting/ap/reconciliation')->assertOk()
            ->assertJsonPath('data.is_reconciled', true)->assertJsonPath('data.rows.0.subledger_balance', fn ($value) => (float) $value === 140.0);

        $this->withHeader('Idempotency-Key', 'supplier-payment-multi-settle')
            ->postJson('/api/v1/accounting/supplier-payments', [
                'supplier_id' => $f['supplier']->id, 'branch_id' => $f['branch']->id, 'payment_date' => '2026-12-16',
                'bank_account_id' => $f['bankAccount']->id, 'amount' => '140.0000',
                'allocations' => [
                    ['ap_open_item_id' => $f['openItem']->id, 'allocated_amount' => '60.0000'],
                    ['ap_open_item_id' => $second->id, 'allocated_amount' => '80.0000'],
                ],
            ])->assertCreated()->assertJsonPath('data.amount', '140.0000');

        $this->assertDatabaseHas('ap_open_items', ['id' => $f['openItem']->id, 'outstanding_amount' => '0.0000', 'status' => 'paid']);
        $this->assertDatabaseHas('ap_open_items', ['id' => $second->id, 'outstanding_amount' => '0.0000', 'status' => 'paid']);
        $this->getJson('/api/v1/accounting/ap/reconciliation')->assertOk()
            ->assertJsonPath('data.is_reconciled', true)
            ->assertJsonPath('data.rows.0.subledger_balance', fn ($value) => (float) $value === 0.0)
            ->assertJsonPath('data.rows.0.ledger_balance', fn ($value) => (float) $value === 0.0);
    }


    public function test_supplier_payment_journal_can_be_matched_and_closed_in_bank_reconciliation(): void
    {
        $f = $this->fixtures();
        $payment = $this->actingAs($f['user'], 'web')->withHeader('Idempotency-Key', 'supplier-payment-bank-match')
            ->postJson('/api/v1/accounting/supplier-payments', [
                'supplier_id' => $f['supplier']->id, 'branch_id' => $f['branch']->id,
                'payment_date' => '2026-12-16', 'bank_account_id' => $f['bankAccount']->id,
                'amount' => '100.0000', 'payment_method' => 'bank_transfer',
                'allocations' => [['ap_open_item_id' => $f['openItem']->id, 'allocated_amount' => '100.0000']],
            ])->assertCreated();
        $bankJournalLineId = JournalLine::query()
            ->where('journal_entry_id', $payment->json('data.journal_entry_id'))
            ->where('account_id', $f['bankAccount']->id)->value('id');
        $this->assertNotNull($bankJournalLineId);

        $csv = UploadedFile::fake()->createWithContent(
            'supplier-payment.csv',
            "transaction_date,description,reference,amount,running_balance\n2026-12-16,Supplier payment,BANK-PAY-001,-100.0000,-100.0000\n"
        );
        $batch = $this->withHeader('Idempotency-Key', 'supplier-payment-bank-import')
            ->post('/api/v1/accounting/bank-reconciliation/imports', [
                'bank_account_id' => $f['bankAccount']->id, 'branch_id' => $f['branch']->id,
                'statement_start_date' => '2026-12-01', 'statement_end_date' => '2026-12-31', 'file' => $csv,
            ])->assertCreated()->json('data.id');
        $lineId = (int) \DB::table('bank_statement_lines')
            ->where('bank_statement_import_id', $batch)->value('id');

        $this->getJson("/api/v1/accounting/bank-reconciliation/lines/{$lineId}/candidates")
            ->assertOk()->assertJsonFragment(['id' => $bankJournalLineId]);
        $this->withHeader('Idempotency-Key', 'supplier-payment-bank-match-line')
            ->postJson("/api/v1/accounting/bank-reconciliation/lines/{$lineId}/match", [
                'journal_line_id' => $bankJournalLineId,
            ])->assertOk()->assertJsonPath('data.matched_journal_line_id', $bankJournalLineId);
        $this->withHeader('Idempotency-Key', 'supplier-payment-bank-close')
            ->postJson("/api/v1/accounting/bank-reconciliation/imports/{$batch}/close", [])
            ->assertOk()->assertJsonPath('data.status', 'closed');
        $this->assertDatabaseHas('bank_reconciliation_audit_events', [
            'bank_statement_import_id' => $batch, 'event_type' => 'matched',
        ]);
        $this->assertDatabaseHas('bank_statement_imports', ['id' => $batch, 'status' => 'closed']);
        $this->getJson('/api/v1/accounting/ap/reconciliation')->assertOk()
            ->assertJsonPath('data.is_reconciled', true)
            ->assertJsonPath('data.rows.0.subledger_balance', fn ($value) => (float) $value === 0.0)
            ->assertJsonPath('data.rows.0.ledger_balance', fn ($value) => (float) $value === 0.0);
    }
}
