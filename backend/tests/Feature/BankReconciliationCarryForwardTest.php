<?php

namespace Tests\Feature;

use App\Models\BankReconciliationCarryForward;
use App\Models\BankStatementLine;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\CompanyProfile;
use App\Models\Currency;
use App\Models\FinancialPeriod;
use App\Models\FinancialYear;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class BankReconciliationCarryForwardTest extends TestCase
{
    use RefreshDatabase;

    public function test_outstanding_bank_transaction_carries_into_next_period_and_clears_without_mutating_closed_snapshot(): void
    {
        $user = User::query()->create(['name' => 'Bank Operator', 'email' => 'bank-operator@example.test', 'password' => 'StrongPassword!123']);
        $role = Role::query()->create(['code' => 'BANK_OP', 'name' => 'Bank Operator']);
        foreach (['accounting.bank-reconciliation.view', 'accounting.bank-reconciliation.import', 'accounting.bank-reconciliation.match', 'accounting.bank-reconciliation.close'] as $code) {
            $role->permissions()->attach(Permission::query()->create(['code' => $code, 'name' => $code, 'module' => 'accounting']));
        }
        $user->roles()->attach($role, ['assigned_at' => now()]);
        $branch = Branch::query()->create(['code' => 'BANK', 'name' => 'Bank Branch', 'is_active' => true]);
        $user->branchAccess()->attach($branch);
        $currency = Currency::query()->create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 2]);
        CompanyProfile::query()->create(['legal_name' => 'Carry Forward Test Company', 'base_currency_id' => $currency->id]);
        $year = FinancialYear::query()->create(['name' => 'FY-2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'status' => 'open']);
        $nextYear = FinancialYear::query()->create(['name' => 'FY-2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31', 'status' => 'open']);
        $december = FinancialPeriod::query()->create(['financial_year_id' => $year->id, 'period_code' => '2026-12', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'status' => 'open']);
        FinancialPeriod::query()->create(['financial_year_id' => $nextYear->id, 'period_code' => '2027-01', 'start_date' => '2027-01-01', 'end_date' => '2027-01-31', 'status' => 'open']);
        $bank = ChartOfAccount::query()->create(['account_code' => '1111', 'account_name' => 'Operating Bank', 'account_type' => 'ASSET', 'normal_balance' => 'DEBIT', 'cash_bank_type' => 'BANK', 'is_active' => true]);
        $offset = ChartOfAccount::query()->create(['account_code' => '4100', 'account_name' => 'Offset Account', 'account_type' => 'REVENUE', 'normal_balance' => 'CREDIT', 'is_active' => true]);

        $deposit = JournalEntry::query()->create(['journal_no' => 'JRN-DEC-001', 'branch_id' => $branch->id, 'period_id' => $december->id, 'journal_date' => '2026-12-15', 'description' => 'Deposit shown on December statement', 'currency_id' => $currency->id, 'exchange_rate' => '1.00000000', 'status' => 'posted', 'posted_at' => now(), 'created_by' => $user->id]);
        $depositBankLine = JournalLine::query()->create(['journal_entry_id' => $deposit->id, 'line_no' => 1, 'account_id' => $bank->id, 'branch_id' => $branch->id, 'currency_id' => $currency->id, 'foreign_debit' => '200.0000', 'foreign_credit' => '0.0000', 'base_debit' => '200.0000', 'base_credit' => '0.0000', 'created_by' => $user->id]);
        JournalLine::query()->create(['journal_entry_id' => $deposit->id, 'line_no' => 2, 'account_id' => $offset->id, 'branch_id' => $branch->id, 'currency_id' => $currency->id, 'foreign_debit' => '0.0000', 'foreign_credit' => '200.0000', 'base_debit' => '0.0000', 'base_credit' => '200.0000', 'created_by' => $user->id]);

        $payment = JournalEntry::query()->create(['journal_no' => 'JRN-DEC-002', 'branch_id' => $branch->id, 'period_id' => $december->id, 'journal_date' => '2026-12-30', 'description' => 'Payment not yet cleared by bank', 'currency_id' => $currency->id, 'exchange_rate' => '1.00000000', 'status' => 'posted', 'posted_at' => now(), 'created_by' => $user->id]);
        $paymentBankLine = JournalLine::query()->create(['journal_entry_id' => $payment->id, 'line_no' => 1, 'account_id' => $bank->id, 'branch_id' => $branch->id, 'currency_id' => $currency->id, 'foreign_debit' => '0.0000', 'foreign_credit' => '100.0000', 'base_debit' => '0.0000', 'base_credit' => '100.0000', 'created_by' => $user->id]);
        JournalLine::query()->create(['journal_entry_id' => $payment->id, 'line_no' => 2, 'account_id' => $offset->id, 'branch_id' => $branch->id, 'currency_id' => $currency->id, 'foreign_debit' => '100.0000', 'foreign_credit' => '0.0000', 'base_debit' => '100.0000', 'base_credit' => '0.0000', 'created_by' => $user->id]);

        $this->actingAs($user, 'web');
        $decemberFile = UploadedFile::fake()->createWithContent('december.csv', "transaction_date,description,reference,amount,running_balance\n2026-12-15,Customer deposit,DEP-001,200.0000,200.0000\n");
        $decemberBatch = $this->withHeader('Idempotency-Key', 'carry-forward-december-import')->post('/api/v1/accounting/bank-reconciliation/imports', ['bank_account_id' => $bank->id, 'branch_id' => $branch->id, 'statement_start_date' => '2026-12-01', 'statement_end_date' => '2026-12-31', 'file' => $decemberFile])->assertCreated()->json('data.id');
        $decemberLine = (int) \DB::table('bank_statement_lines')->where('bank_statement_import_id', $decemberBatch)->value('id');
        $this->getJson("/api/v1/accounting/bank-reconciliation/lines/{$decemberLine}/candidates")->assertOk()->assertJsonFragment(['id' => $depositBankLine->id]);
        $this->withHeader('Idempotency-Key', 'carry-forward-december-match')->postJson("/api/v1/accounting/bank-reconciliation/lines/{$decemberLine}/match", ['journal_line_id' => $depositBankLine->id])->assertOk();
        $this->withHeader('Idempotency-Key', 'carry-forward-december-close')->postJson("/api/v1/accounting/bank-reconciliation/imports/{$decemberBatch}/close", [])->assertOk()->assertJsonPath('data.status', 'closed');

        $carryForward = BankReconciliationCarryForward::query()->where('journal_line_id', $paymentBankLine->id)->firstOrFail();
        $this->assertSame($decemberBatch, $carryForward->source_import_id);
        $closedSnapshot = \DB::table('bank_statement_imports')->where('id', $decemberBatch)->value('closing_snapshot');

        $januaryFile = UploadedFile::fake()->createWithContent('january.csv', "transaction_date,description,reference,amount,running_balance\n2027-01-03,Payment cleared,PMT-001,-100.0000,100.0000\n");
        $januaryBatch = $this->withHeader('Idempotency-Key', 'carry-forward-january-import')->post('/api/v1/accounting/bank-reconciliation/imports', ['bank_account_id' => $bank->id, 'branch_id' => $branch->id, 'statement_start_date' => '2027-01-01', 'statement_end_date' => '2027-01-31', 'file' => $januaryFile])->assertCreated()->json('data.id');
        $januaryLine = (int) \DB::table('bank_statement_lines')->where('bank_statement_import_id', $januaryBatch)->value('id');
        $this->getJson("/api/v1/accounting/bank-reconciliation/lines/{$januaryLine}/candidates")->assertOk()->assertJsonFragment(['id' => $paymentBankLine->id]);
        $this->withHeader('Idempotency-Key', 'carry-forward-january-match')->postJson("/api/v1/accounting/bank-reconciliation/lines/{$januaryLine}/match", ['journal_line_id' => $paymentBankLine->id])->assertOk();

        // A cleared carry-forward must not be offered or reusable by another statement line.
        $duplicateStatementLine = BankStatementLine::query()->create([
            'bank_statement_import_id' => $januaryBatch,
            'bank_account_id' => $bank->id,
            'transaction_date' => '2027-01-04',
            'description' => 'Duplicate clearing attempt',
            'reference' => 'PMT-001-DUP',
            'amount' => '-100.0000',
            'fingerprint' => hash('sha256', 'duplicate-clearing-attempt'),
        ]);
        $this->getJson("/api/v1/accounting/bank-reconciliation/lines/{$duplicateStatementLine->id}/candidates")
            ->assertOk()->assertJsonMissing(['id' => $paymentBankLine->id]);
        $this->withHeader('Idempotency-Key', 'carry-forward-duplicate-match')->postJson("/api/v1/accounting/bank-reconciliation/lines/{$duplicateStatementLine->id}/match", ['journal_line_id' => $paymentBankLine->id])
            ->assertUnprocessable();
        $duplicateStatementLine->delete();

        // Overlapping periods for the same bank account and branch are rejected.
        $overlappingFile = UploadedFile::fake()->createWithContent('overlap.csv', "transaction_date,description,reference,amount\n2027-01-20,Overlap check,OVL-001,1.0000\n");
        $this->withHeader('Idempotency-Key', 'carry-forward-overlap-import')->post('/api/v1/accounting/bank-reconciliation/imports', [
            'bank_account_id' => $bank->id,
            'branch_id' => $branch->id,
            'statement_start_date' => '2027-01-15',
            'statement_end_date' => '2027-01-31',
            'file' => $overlappingFile,
        ])->assertUnprocessable()->assertJsonValidationErrors('statement_start_date');
        $carryForward->refresh();
        $this->assertSame($januaryLine, $carryForward->cleared_by_statement_line_id);
        $this->assertSame('2027-01-03', $carryForward->cleared_at->toDateString());
        $this->assertSame($closedSnapshot, \DB::table('bank_statement_imports')->where('id', $decemberBatch)->value('closing_snapshot'));
        $this->withHeader('Idempotency-Key', 'carry-forward-january-close')->postJson("/api/v1/accounting/bank-reconciliation/imports/{$januaryBatch}/close", [])->assertOk()->assertJsonPath('data.status', 'closed');
        $this->assertDatabaseHas('bank_reconciliation_audit_events', ['bank_statement_import_id' => $januaryBatch, 'event_type' => 'carry_forward_cleared']);
        $this->assertDatabaseHas('bank_statement_imports', ['id' => $decemberBatch, 'status' => 'closed']);
    }
}
