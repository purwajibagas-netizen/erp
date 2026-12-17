<?php

namespace Tests\Feature;

use App\Models\AccountPostingMappingLeg;
use App\Models\AccountPostingMappingVersion;
use App\Models\ApOpenItem;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\Currency;
use App\Models\DocumentSequence;
use App\Models\FinancialPeriod;
use App\Models\FinancialYear;
use App\Models\Permission;
use App\Models\PurchaseInvoice;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierCreditBalance;
use App\Models\SupplierCreditNote;
use App\Models\SupplierGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SupplierCreditSettlementApiTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $permissionCodes = [
            'purchasing.credit-notes.view',
            'purchasing.credit-notes.apply',
            'purchasing.credit-notes.refund.view',
            'purchasing.credit-notes.refund.manage',
            'purchasing.credit-notes.refund.approve',
            'purchasing.credit-notes.refund.process',
        ];
        $role = Role::create(['code' => 'CREDIT_SETTLEMENT', 'name' => 'Credit Settlement']);
        foreach ($permissionCodes as $code) {
            $role->permissions()->attach(Permission::create(['code' => $code, 'name' => $code, 'module' => 'purchasing']));
        }

        $branch = Branch::create(['code' => 'SET-BR', 'name' => 'Settlement Branch']);
        $users = [];
        foreach (['requester', 'approver', 'processor'] as $name) {
            $user = User::create(['name' => ucfirst($name), 'email' => $name.'@settlement.test', 'password' => 'StrongPassword!123']);
            $user->roles()->attach($role, ['assigned_at' => now()]);
            $user->branchAccess()->attach($branch);
            $users[$name] = $user;
        }

        $currency = Currency::create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 2]);
        DB::table('company_profile')->updateOrInsert(
            ['singleton_key' => 1],
            ['legal_name' => 'ERP Settlement Test', 'base_currency_id' => $currency->id, 'timezone' => 'Asia/Jakarta', 'created_at' => now(), 'updated_at' => now()]
        );
        $group = SupplierGroup::create(['code' => 'SET-GRP', 'name' => 'Settlement Supplier Group']);
        $supplier = Supplier::create(['code' => 'SET-SUP', 'name' => 'Settlement Supplier', 'supplier_group_id' => $group->id]);

        $apAccount = ChartOfAccount::create([
            'account_code' => 'SET-AP', 'account_name' => 'AP Control', 'account_type' => 'LIABILITY',
            'normal_balance' => 'CREDIT', 'is_control_account' => true, 'is_active' => true,
        ]);
        $balanceAccount = ChartOfAccount::create([
            'account_code' => 'SET-CREDIT', 'account_name' => 'Supplier Credit Balance', 'account_type' => 'LIABILITY',
            'normal_balance' => 'CREDIT', 'is_active' => true,
        ]);
        $bankAccount = ChartOfAccount::create([
            'account_code' => 'SET-BANK', 'account_name' => 'Settlement Bank', 'account_type' => 'ASSET',
            'normal_balance' => 'DEBIT', 'cash_bank_type' => 'BANK', 'is_active' => true,
        ]);

        $invoice = PurchaseInvoice::create([
            'document_no' => 'PI-SET-001', 'branch_id' => $branch->id, 'supplier_id' => $supplier->id,
            'supplier_invoice_no' => 'SUP-SET-001', 'invoice_date' => '2026-12-10', 'due_date' => '2026-12-30',
            'currency_id' => $currency->id, 'exchange_rate' => '1.00000000', 'status' => 'posted',
            'matching_status' => 'matched', 'subtotal' => '80.0000', 'tax_total' => '0.0000',
            'grand_total' => '80.0000', 'posted_at' => now(), 'created_by' => $users['requester']->id,
        ]);
        $openItem = ApOpenItem::create([
            'purchase_invoice_id' => $invoice->id, 'supplier_id' => $supplier->id, 'branch_id' => $branch->id,
            'currency_id' => $currency->id, 'ap_account_id' => $apAccount->id, 'invoice_date' => '2026-12-10',
            'due_date' => '2026-12-30', 'original_amount' => '80.0000', 'outstanding_amount' => '80.0000', 'status' => 'open',
        ]);

        $note = SupplierCreditNote::create([
            'document_no' => 'SCN-SET-001', 'supplier_id' => $supplier->id, 'branch_id' => $branch->id,
            'currency_id' => $currency->id, 'credit_date' => '2026-12-16', 'status' => 'posted',
            'origin_type' => 'standalone', 'reason_code' => 'PRICE_ADJUSTMENT', 'description' => 'Settlement test credit',
            'evidence' => ['supplier-advice:SET-001'], 'amount' => '100.0000', 'standalone_amount' => '100.0000',
            'allocated_amount' => '0.0000', 'credit_balance_amount' => '100.0000', 'requested_by' => $users['requester']->id,
            'posted_at' => now(),
        ]);
        $balance = SupplierCreditBalance::create([
            'supplier_id' => $supplier->id, 'currency_id' => $currency->id, 'balance_amount' => '100.0000',
        ]);

        $year = FinancialYear::create(['name' => 'FY2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'status' => 'open']);
        FinancialPeriod::create([
            'financial_year_id' => $year->id, 'period_code' => '2026-12',
            'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'status' => 'open',
        ]);
        foreach (['supplier_credit_application' => 'SCA', 'supplier_refund' => 'SRF', 'journal_entry' => 'JE'] as $type => $prefix) {
            DocumentSequence::create([
                'document_type' => $type, 'branch_id' => $branch->id, 'financial_year_id' => $year->id,
                'prefix' => $prefix, 'period_format' => 'year', 'reset_policy' => 'year',
                'next_number' => 1, 'padding' => 5, 'is_active' => true,
            ]);
        }

        $this->mapping('supplier_credit_balance', 'application', $users['requester']->id, $users['approver']->id, [
            ['DEBIT', $balanceAccount->id, 'supplier_credit_balance'],
            ['CREDIT', $apAccount->id, 'ap_control'],
        ]);
        $this->mapping('supplier_refund', 'posting', $users['requester']->id, $users['approver']->id, [
            ['DEBIT', $balanceAccount->id, 'supplier_credit_balance'],
            ['CREDIT', $bankAccount->id, 'cash_bank'],
        ]);

        return compact('branch', 'users', 'currency', 'supplier', 'invoice', 'openItem', 'note', 'balance', 'bankAccount');
    }

    private function mapping(string $event, string $effect, int $creator, int $activator, array $legs): void
    {
        $mapping = AccountPostingMappingVersion::create([
            'mapping_code' => strtoupper($event.'-'.$effect), 'mapping_name' => 'Settlement '.$event.' '.$effect,
            'source_module' => 'purchasing', 'source_event_key' => $event, 'event_schema_version' => '1',
            'effect_key' => $effect, 'effective_from' => '2026-01-01', 'version' => 1, 'status' => 'active',
            'created_by' => $creator, 'activated_by' => $activator, 'activated_at' => now(),
        ]);
        foreach ($legs as $index => [$side, $accountId, $description]) {
            AccountPostingMappingLeg::create([
                'mapping_version_id' => $mapping->id, 'line_no' => $index + 1,
                'side' => $side, 'account_id' => $accountId, 'description' => $description,
            ]);
        }
    }

    public function test_supplier_credit_balance_application_posts_journal_and_reduces_ap_and_balance_atomically(): void
    {
        $f = $this->fixture();
        $response = $this->actingAs($f['users']['requester'], 'web')
            ->withHeader('Idempotency-Key', 'settlement-application-001')
            ->postJson('/api/v1/purchasing/supplier-credit-balances/apply', [
                'supplier_id' => $f['supplier']->id, 'branch_id' => $f['branch']->id, 'currency_id' => $f['currency']->id,
                'supplier_credit_note_id' => $f['note']->id, 'ap_open_item_id' => $f['openItem']->id,
                'amount' => '20.0000', 'application_date' => '2026-12-16',
            ])->assertCreated()->assertJsonPath('data.amount', '20.0000');

        $applicationId = (int) $response->json('data.id');
        $journalId = (int) $response->json('data.journal_entry_id');
        $this->assertSame('60.0000', $f['openItem']->fresh()->outstanding_amount);
        $this->assertSame('80.0000', $f['balance']->fresh()->balance_amount);
        $this->assertDatabaseHas('journal_entries', ['id' => $journalId, 'source_type' => 'supplier_credit_balance_application', 'source_id' => $applicationId, 'status' => 'posted']);
        $this->assertDatabaseCount('journal_lines', 2);
        $this->assertDatabaseHas('supplier_credit_settlement_movements', [
            'source_type' => 'application', 'source_id' => $applicationId, 'amount_delta' => '-20.0000', 'balance_after' => '80.0000',
        ]);

        $this->actingAs($f['users']['requester'], 'web')
            ->withHeader('Idempotency-Key', 'settlement-application-overdraw')
            ->postJson('/api/v1/purchasing/supplier-credit-balances/apply', [
                'supplier_id' => $f['supplier']->id, 'branch_id' => $f['branch']->id, 'currency_id' => $f['currency']->id,
                'supplier_credit_note_id' => $f['note']->id, 'ap_open_item_id' => $f['openItem']->id,
                'amount' => '61.0000', 'application_date' => '2026-12-16',
            ])->assertUnprocessable();
        $this->assertSame('60.0000', $f['openItem']->fresh()->outstanding_amount);
        $this->assertSame('80.0000', $f['balance']->fresh()->balance_amount);
        $this->assertDatabaseCount('supplier_credit_balance_applications', 1);
    }

    public function test_supplier_refund_requires_segregated_approval_and_posts_journal_before_reducing_balance(): void
    {
        $f = $this->fixture();
        $created = $this->actingAs($f['users']['requester'], 'web')
            ->withHeader('Idempotency-Key', 'settlement-refund-request-001')
            ->postJson('/api/v1/purchasing/supplier-refunds', [
                'supplier_id' => $f['supplier']->id, 'branch_id' => $f['branch']->id, 'currency_id' => $f['currency']->id,
                'bank_account_id' => $f['bankAccount']->id, 'amount' => '25.0000',
                'reason' => 'Supplier requested return of excess credit', 'evidence' => ['refund-request:SET-001'],
                'reference_no' => 'TRANSFER-SET-001',
            ])->assertCreated()->assertJsonPath('data.status', 'submitted');
        $refundId = (int) $created->json('data.id');
        $this->assertSame('100.0000', $f['balance']->fresh()->balance_amount);

        $this->actingAs($f['users']['requester'], 'web')
            ->withHeader('Idempotency-Key', 'settlement-refund-self-approve')
            ->postJson("/api/v1/purchasing/supplier-refunds/{$refundId}/approve", [])->assertUnprocessable();
        $this->app['auth']->forgetGuards();
        $this->actingAs($f['users']['approver'], 'web')
            ->withHeader('Idempotency-Key', 'settlement-refund-approve-001')
            ->postJson("/api/v1/purchasing/supplier-refunds/{$refundId}/approve", [])
            ->assertOk()->assertJsonPath('data.status', 'approved');

        $this->actingAs($f['users']['approver'], 'web')
            ->withHeader('Idempotency-Key', 'settlement-refund-approver-process')
            ->postJson("/api/v1/purchasing/supplier-refunds/{$refundId}/process", [])->assertUnprocessable();
        $this->app['auth']->forgetGuards();
        $processed = $this->actingAs($f['users']['processor'], 'web')
            ->withHeader('Idempotency-Key', 'settlement-refund-process-001')
            ->postJson("/api/v1/purchasing/supplier-refunds/{$refundId}/process", [])
            ->assertOk()->assertJsonPath('data.status', 'processed');
        $journalId = (int) $processed->json('data.journal_entry.id');

        $this->assertSame('75.0000', $f['balance']->fresh()->balance_amount);
        $this->assertDatabaseHas('journal_entries', ['id' => $journalId, 'source_type' => 'supplier_refund', 'source_id' => $refundId, 'status' => 'posted']);
        $this->assertDatabaseCount('journal_lines', 2);
        $this->assertDatabaseHas('supplier_credit_settlement_movements', [
            'source_type' => 'refund', 'source_id' => $refundId, 'amount_delta' => '-25.0000', 'balance_after' => '75.0000',
        ]);

        $this->actingAs($f['users']['processor'], 'web')
            ->withHeader('Idempotency-Key', 'settlement-refund-duplicate-process')
            ->postJson("/api/v1/purchasing/supplier-refunds/{$refundId}/process", [])->assertUnprocessable();
        $this->assertSame('75.0000', $f['balance']->fresh()->balance_amount);
        $this->assertDatabaseCount('journal_entries', 1);
    }
}
