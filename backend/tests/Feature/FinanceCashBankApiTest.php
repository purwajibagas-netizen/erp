<?php

namespace Tests\Feature;

use App\Models\BankReconciliation;
use App\Models\BankTransfer;
use App\Models\CashBankAccount;
use App\Models\ChartOfAccount;
use App\Models\Currency;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceCashBankApiTest extends TestCase
{
    use RefreshDatabase;

    private function actor(bool $withDuplicateOverride = false): User
    {
        $user = User::create(['name' => 'Treasury Operator', 'email' => 'treasury@example.test', 'password' => 'StrongPassword!123']);
        $role = Role::create(['code' => 'TREASURY', 'name' => 'Treasury']);
        $permissionCodes = ['finance.cash-bank.view', 'finance.cash-bank.manage', 'finance.bank-reconciliation.view', 'finance.bank-reconciliation.manage'];
        if ($withDuplicateOverride) {
            $permissionCodes[] = 'finance.bank-transfers.duplicate.override';
        }
        foreach ($permissionCodes as $code) {
            $permission = Permission::create(['code' => $code, 'name' => $code, 'module' => 'finance']);
            $role->permissions()->attach($permission);
        }
        $user->roles()->attach($role, ['assigned_at' => now()]);
        return $user;
    }

    private function account(): CashBankAccount
    {
        $currency = Currency::query()->create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 2]);
        $gl = ChartOfAccount::query()->create(['account_code' => '1000', 'account_name' => 'Cash', 'account_type' => 'asset', 'normal_balance' => 'debit']);
        return CashBankAccount::query()->create(['code' => 'BANK-01', 'name' => 'Operating Bank', 'account_type' => 'bank', 'currency_id' => $currency->id, 'gl_account_id' => $gl->id]);
    }

    public function test_cash_bank_account_transaction_transfer_and_reconciliation_can_be_created(): void
    {
        $this->actingAs($this->actor(), 'web');
        $account = $this->account();
        $other = CashBankAccount::query()->create(['code' => 'BANK-02', 'name' => 'Reserve Bank', 'account_type' => 'bank', 'currency_id' => $account->currency_id, 'gl_account_id' => $account->gl_account_id]);
        $this->postJson('/api/v1/finance/cash-bank/transactions', [
            'transaction_no' => 'CB-0001', 'account_id' => $account->id, 'transaction_type' => 'receipt',
            'transaction_date' => '2027-01-10', 'currency_id' => $account->currency_id,
            'amount' => '100.0000',
        ])->assertCreated();
                $this->assertDatabaseHas('cash_bank_transactions', [
            'transaction_no' => 'CB-0001', 'base_amount' => '100.0000', 'status' => 'draft', 'journal_entry_id' => null,
        ]);
$this->postJson('/api/v1/finance/bank-transfers', [
            'transfer_no' => 'BT-0001', 'from_account_id' => $account->id, 'to_account_id' => $other->id,
            'transfer_date' => '2027-01-11', 'currency_id' => $account->currency_id,
            'amount' => '20.0000', 'fee_amount' => '0.0000', 'status' => 'posted',
        ])->assertCreated();
        $created = $this->postJson('/api/v1/finance/bank-reconciliations', [
            'account_id' => $account->id, 'statement_start' => '2027-01-01', 'statement_end' => '2027-01-31',
            'opening_balance' => '0.0000', 'closing_balance' => '100.0000', 'status' => 'posted',
            'lines' => [['statement_date' => '2027-01-10', 'statement_ref' => 'STMT-1', 'statement_amount' => '100.0000', 'match_status' => 'unmatched']],
        ])->assertCreated();
        $this->getJson('/api/v1/finance/bank-reconciliations')->assertOk()->assertJsonCount(1, 'data');
        $this->assertDatabaseHas('bank_reconciliation_lines', ['reconciliation_id' => $created->json('data.id'), 'match_status' => 'unmatched']);
        $this->assertDatabaseHas('bank_transfers', ['transfer_no' => 'BT-0001', 'status' => 'draft']);
        $this->assertDatabaseHas('bank_reconciliations', ['id' => $created->json('data.id'), 'status' => 'draft']);
    }

    public function test_reconciliation_can_be_created_with_initial_statement_line(): void
    {
        $this->actingAs($this->actor(), 'web');
        $account = $this->account();

        $response = $this->postJson('/api/v1/finance/bank-reconciliations', [
            'account_id' => $account->id,
            'statement_start' => '2027-02-01',
            'statement_end' => '2027-02-28',
            'opening_balance' => '10.0000',
            'closing_balance' => '35.0000',
            'status' => 'draft',
            'lines' => [[
                'statement_date' => '2027-02-12',
                'statement_ref' => 'STMT-2027-02-12',
                'statement_amount' => '25.0000',
                'match_status' => 'unmatched',
            ]],
        ])->assertCreated();

        $this->assertDatabaseHas('bank_reconciliation_lines', [
            'reconciliation_id' => $response->json('data.id'),
            'statement_ref' => 'STMT-2027-02-12',
            'statement_amount' => '25.0000',
            'match_status' => 'unmatched',
        ]);
    }

    public function test_reconciliation_creation_persists_initial_statement_line(): void
    {
        $this->actingAs($this->actor(), 'web');
        $account = $this->account();

        $response = $this->postJson('/api/v1/finance/bank-reconciliations', [
            'account_id' => $account->id,
            'statement_start' => '2027-02-01',
            'statement_end' => '2027-02-28',
            'opening_balance' => '10.0000',
            'closing_balance' => '35.0000',
            'status' => 'draft',
            'lines' => [[
                'statement_date' => '2027-02-12',
                'statement_ref' => 'STMT-2027-02-12',
                'statement_amount' => '25.0000',
                'match_status' => 'unmatched',
            ]],
        ])->assertCreated();

        $this->assertDatabaseHas('bank_reconciliation_lines', [
            'reconciliation_id' => $response->json('data.id'),
            'statement_ref' => 'STMT-2027-02-12',
            'statement_amount' => '25.0000',
            'match_status' => 'unmatched',
        ]);
    }

    public function test_reconciliation_rejects_statement_line_outside_period_and_rolls_back(): void
    {
        $this->actingAs($this->actor(), 'web');
        $account = $this->account();

        $this->postJson('/api/v1/finance/bank-reconciliations', [
            'account_id' => $account->id,
            'statement_start' => '2027-03-01',
            'statement_end' => '2027-03-31',
            'opening_balance' => '0.0000',
            'closing_balance' => '50.0000',
            'status' => 'draft',
            'lines' => [[
                'statement_date' => '2027-04-01',
                'statement_ref' => 'OUTSIDE-PERIOD',
                'statement_amount' => '50.0000',
                'match_status' => 'unmatched',
            ]],
        ])->assertUnprocessable();

        $this->assertDatabaseMissing('bank_reconciliations', [
            'account_id' => $account->id,
            'statement_start' => '2027-03-01',
            'statement_end' => '2027-03-31',
        ]);
        $this->assertDatabaseMissing('bank_reconciliation_lines', [
            'statement_ref' => 'OUTSIDE-PERIOD',
        ]);
    }

    public function test_reconciliation_line_can_be_matched_to_transaction_from_same_account(): void
    {
        $this->actingAs($this->actor(), 'web');
        $account = $this->account();
        $reconciliation = BankReconciliation::query()->create([
            'account_id' => $account->id, 'statement_start' => '2027-01-01', 'statement_end' => '2027-01-31',
            'opening_balance' => '0.0000', 'closing_balance' => '75.0000', 'status' => 'draft',
        ]);
        $line = $reconciliation->lines()->create([
            'statement_date' => '2027-01-12', 'statement_ref' => 'BANK-REF-12',
            'statement_amount' => '75.0000', 'match_status' => 'unmatched',
        ]);
        $transaction = \App\Models\CashBankTransaction::query()->create([
            'transaction_no' => 'CB-MATCH-12', 'account_id' => $account->id, 'transaction_type' => 'receipt',
            'transaction_date' => '2027-01-12', 'currency_id' => $account->currency_id,
            'amount' => '75.0000', 'base_amount' => '75.0000', 'status' => 'draft',
        ]);

        $this->patchJson("/api/v1/finance/bank-reconciliation-lines/{$line->id}/match", [
            'bank_transaction_id' => $transaction->id, 'match_status' => 'matched',
        ])->assertOk()->assertJsonPath('data.bank_transaction_id', $transaction->id)
            ->assertJsonPath('data.match_status', 'matched');
    }

    public function test_reconciliation_line_rejects_transaction_from_another_cash_bank_account(): void
    {
        $this->actingAs($this->actor(), 'web');
        $account = $this->account();
        $other = CashBankAccount::query()->create([
            'code' => 'BANK-OTHER', 'name' => 'Other Bank', 'account_type' => 'bank',
            'currency_id' => $account->currency_id, 'gl_account_id' => $account->gl_account_id,
        ]);
        $reconciliation = BankReconciliation::query()->create([
            'account_id' => $account->id, 'statement_start' => '2027-01-01', 'statement_end' => '2027-01-31',
            'opening_balance' => '0.0000', 'closing_balance' => '25.0000', 'status' => 'draft',
        ]);
        $line = $reconciliation->lines()->create([
            'statement_date' => '2027-01-12', 'statement_ref' => 'BANK-REF-OTHER',
            'statement_amount' => '25.0000', 'match_status' => 'unmatched',
        ]);
        $transaction = \App\Models\CashBankTransaction::query()->create([
            'transaction_no' => 'CB-OTHER-12', 'account_id' => $other->id, 'transaction_type' => 'receipt',
            'transaction_date' => '2027-01-12', 'currency_id' => $other->currency_id,
            'amount' => '25.0000', 'base_amount' => '25.0000', 'status' => 'draft',
        ]);

        $this->patchJson("/api/v1/finance/bank-reconciliation-lines/{$line->id}/match", [
            'bank_transaction_id' => $transaction->id, 'match_status' => 'matched',
        ])->assertUnprocessable();
        $this->assertDatabaseHas('bank_reconciliation_lines', ['id' => $line->id, 'bank_transaction_id' => null, 'match_status' => 'unmatched']);
    }

    public function test_non_draft_reconciliation_cannot_be_changed_by_match_endpoint(): void
    {
        $this->actingAs($this->actor(), 'web');
        $account = $this->account();
        $reconciliation = BankReconciliation::query()->create([
            'account_id' => $account->id, 'statement_start' => '2027-01-01', 'statement_end' => '2027-01-31',
            'opening_balance' => '0.0000', 'closing_balance' => '75.0000', 'status' => 'reconciled',
        ]);
        $line = $reconciliation->lines()->create([
            'statement_date' => '2027-01-12', 'statement_ref' => 'LOCKED-RECON',
            'statement_amount' => '75.0000', 'match_status' => 'unmatched',
        ]);

        $this->patchJson("/api/v1/finance/bank-reconciliation-lines/{$line->id}/match", [
            'bank_transaction_id' => null, 'match_status' => 'matched',
        ])->assertUnprocessable();

        $this->assertDatabaseHas('bank_reconciliation_lines', [
            'id' => $line->id, 'bank_transaction_id' => null, 'match_status' => 'unmatched',
        ]);
    }

    public function test_bank_operations_reject_amounts_outside_four_decimal_places(): void
    {
        $this->actingAs($this->actor(), 'web');
        $account = $this->account();
        $other = CashBankAccount::query()->create([
            'code' => 'BANK-PRECISION', 'name' => 'Precision Bank', 'account_type' => 'bank',
            'currency_id' => $account->currency_id, 'gl_account_id' => $account->gl_account_id,
        ]);

        $this->postJson('/api/v1/finance/bank-transfers', [
            'transfer_no' => 'BT-EXCESS-PRECISION', 'from_account_id' => $account->id, 'to_account_id' => $other->id,
            'transfer_date' => '2027-01-11', 'currency_id' => $account->currency_id,
            'amount' => '10.00001', 'fee_amount' => '0.0000',
        ])->assertUnprocessable();

        $this->postJson('/api/v1/finance/bank-transfers', [
            'transfer_no' => 'BT-SCIENTIFIC-FEE', 'from_account_id' => $account->id, 'to_account_id' => $other->id,
            'transfer_date' => '2027-01-11', 'currency_id' => $account->currency_id,
            'amount' => '10.0000', 'fee_amount' => '1e2',
        ])->assertUnprocessable();

        $this->postJson('/api/v1/finance/bank-reconciliations', [
            'account_id' => $account->id, 'statement_start' => '2027-01-01', 'statement_end' => '2027-01-31',
            'opening_balance' => '0.0000', 'closing_balance' => '10.0000',
            'lines' => [[
                'statement_date' => '2027-01-10', 'statement_ref' => 'INVALID-PRECISION',
                'statement_amount' => '10.00001', 'match_status' => 'unmatched',
            ]],
        ])->assertUnprocessable();

        $this->assertDatabaseMissing('bank_transfers', ['transfer_no' => 'BT-EXCESS-PRECISION']);
        $this->assertDatabaseMissing('bank_transfers', ['transfer_no' => 'BT-SCIENTIFIC-FEE']);
        $this->assertDatabaseMissing('bank_reconciliations', ['account_id' => $account->id, 'statement_start' => '2027-01-01']);
    }

    public function test_cash_bank_api_requires_permissions(): void
    {
        $user = User::create(['name' => 'No access', 'email' => 'noaccess@example.test', 'password' => 'StrongPassword!123']);
        $this->actingAs($user, 'web')->getJson('/api/v1/finance/cash-bank/accounts')->assertForbidden();
    }
    public function test_cash_bank_transaction_rejects_client_controlled_lifecycle_and_base_amount_fields(): void
    {
        $this->actingAs($this->actor(), 'web');
        $account = $this->account();

        $this->postJson('/api/v1/finance/cash-bank/transactions', [
            'transaction_no' => 'CB-MALICIOUS',
            'account_id' => $account->id,
            'transaction_type' => 'receipt',
            'transaction_date' => '2027-01-10',
            'currency_id' => $account->currency_id,
            'amount' => '100.0000',
            'base_amount' => '1.0000',
            'status' => 'posted',
            'journal_entry_id' => 999,
        ])->assertUnprocessable();

        $this->assertDatabaseMissing('cash_bank_transactions', ['transaction_no' => 'CB-MALICIOUS']);
    }

    public function test_bank_transfer_rejects_non_idr_until_fx_policy_is_defined(): void
    {
        $this->actingAs($this->actor(), 'web');
        $account = $this->account();
        $eur = Currency::query()->create(['code' => 'EUR', 'name' => 'Euro', 'decimal_places' => 2]);
        $account->update(['currency_id' => $eur->id]);
        $other = CashBankAccount::query()->create([
            'code' => 'BANK-EUR-02', 'name' => 'Euro Reserve', 'account_type' => 'bank',
            'currency_id' => $eur->id, 'gl_account_id' => $account->gl_account_id,
        ]);

        $this->postJson('/api/v1/finance/bank-transfers', [
            'transfer_no' => 'BT-EUR-001',
            'from_account_id' => $account->id,
            'to_account_id' => $other->id,
            'transfer_date' => '2027-01-11',
            'currency_id' => $eur->id,
            'amount' => '10.0000',
            'fee_amount' => '0.0000',
        ])->assertUnprocessable();

        $this->assertDatabaseMissing('bank_transfers', ['transfer_no' => 'BT-EUR-001']);
    }

    public function test_cash_bank_transaction_rejects_non_idr_until_fx_policy_is_defined(): void
    {
        $this->actingAs($this->actor(), 'web');
        $account = $this->account();
        $usd = Currency::query()->create(['code' => 'USD', 'name' => 'US Dollar', 'decimal_places' => 2]);
        $account->update(['currency_id' => $usd->id]);

        $this->postJson('/api/v1/finance/cash-bank/transactions', [
            'transaction_no' => 'CB-USD-001',
            'account_id' => $account->id,
            'transaction_type' => 'receipt',
            'transaction_date' => '2027-01-10',
            'currency_id' => $usd->id,
            'amount' => '10.0000',
        ])->assertUnprocessable();

        $this->assertDatabaseMissing('cash_bank_transactions', ['transaction_no' => 'CB-USD-001']);
    }


    public function test_duplicate_external_bank_reference_returns_warning_without_override(): void
    {
        $this->actingAs($this->actor(), 'web');
        $account = $this->account();
        $other = CashBankAccount::query()->create([
            'code' => 'BANK-DUP-01', 'name' => 'Duplicate Target', 'account_type' => 'bank',
            'currency_id' => $account->currency_id, 'gl_account_id' => $account->gl_account_id,
        ]);
        $existing = BankTransfer::query()->create([
            'transfer_no' => 'BT-EXISTING-REF', 'from_account_id' => $account->id,
            'to_account_id' => $other->id, 'transfer_date' => '2027-01-11',
            'currency_id' => $account->currency_id, 'amount' => '20.0000',
            'fee_amount' => '0.0000', 'external_bank_reference' => 'EXT-REF-001', 'status' => 'draft',
        ]);

        $this->withHeader('Idempotency-Key', 'bank-transfer-duplicate-warning-01')
            ->postJson('/api/v1/finance/bank-transfers', [
                'transfer_no' => 'BT-DUP-WARN', 'from_account_id' => $account->id,
                'to_account_id' => $other->id, 'transfer_date' => '2027-01-12',
                'currency_id' => $account->currency_id, 'amount' => '35.0000',
                'fee_amount' => '0.0000', 'external_bank_reference' => 'EXT-REF-001',
            ])
            ->assertConflict()
            ->assertJsonPath('code', 'BANK_TRANSFER_POTENTIAL_DUPLICATE')
            ->assertJsonPath('duplicates.0.id', $existing->id);

        $this->assertDatabaseMissing('bank_transfers', ['transfer_no' => 'BT-DUP-WARN']);
    }

    public function test_authorized_duplicate_override_creates_transfer_and_append_only_audit(): void
    {
        $this->actingAs($this->actor(withDuplicateOverride: true), 'web');
        $account = $this->account();
        $other = CashBankAccount::query()->create([
            'code' => 'BANK-DUP-02', 'name' => 'Duplicate Target', 'account_type' => 'bank',
            'currency_id' => $account->currency_id, 'gl_account_id' => $account->gl_account_id,
        ]);
        $existing = BankTransfer::query()->create([
            'transfer_no' => 'BT-EXISTING-OVERRIDE', 'from_account_id' => $account->id,
            'to_account_id' => $other->id, 'transfer_date' => '2027-01-11',
            'currency_id' => $account->currency_id, 'amount' => '20.0000',
            'fee_amount' => '0.0000', 'external_bank_reference' => 'EXT-REF-002', 'status' => 'draft',
        ]);

        $response = $this->withHeader('Idempotency-Key', 'bank-transfer-duplicate-override-01')
            ->postJson('/api/v1/finance/bank-transfers', [
                'transfer_no' => 'BT-DUP-OVERRIDE', 'from_account_id' => $account->id,
                'to_account_id' => $other->id, 'transfer_date' => '2027-01-12',
                'currency_id' => $account->currency_id, 'amount' => '35.0000',
                'fee_amount' => '0.0000', 'external_bank_reference' => 'EXT-REF-002',
                'duplicate_override' => true,
                'duplicate_override_reason' => 'Konfirmasi mutasi bank menunjukkan transaksi ini berbeda.',
            ])->assertCreated();

        $this->assertDatabaseHas('bank_transfers', [
            'id' => $response->json('data.id'),
            'transfer_no' => 'BT-DUP-OVERRIDE',
            'external_bank_reference' => 'EXT-REF-002',
            'status' => 'draft',
        ]);
        $this->assertDatabaseHas('bank_transfer_duplicate_override_audits', [
            'bank_transfer_id' => $response->json('data.id'),
            'actor_id' => auth()->id(),
            'reason' => 'Konfirmasi mutasi bank menunjukkan transaksi ini berbeda.',
        ]);
        $this->assertDatabaseHas('bank_transfer_duplicate_override_audits', [
            'bank_transfer_id' => $response->json('data.id'),
            'duplicate_transfer_ids' => json_encode([(int) $existing->id]),
        ]);
    }

    public function test_duplicate_override_requires_dedicated_permission(): void
    {
        $this->actingAs($this->actor(), 'web');
        $account = $this->account();
        $other = CashBankAccount::query()->create([
            'code' => 'BANK-DUP-03', 'name' => 'Duplicate Target', 'account_type' => 'bank',
            'currency_id' => $account->currency_id, 'gl_account_id' => $account->gl_account_id,
        ]);
        BankTransfer::query()->create([
            'transfer_no' => 'BT-EXISTING-DENIED', 'from_account_id' => $account->id,
            'to_account_id' => $other->id, 'transfer_date' => '2027-01-11',
            'currency_id' => $account->currency_id, 'amount' => '20.0000',
            'fee_amount' => '0.0000', 'external_bank_reference' => 'EXT-REF-003', 'status' => 'draft',
        ]);

        $this->withHeader('Idempotency-Key', 'bank-transfer-duplicate-denied-01')
            ->postJson('/api/v1/finance/bank-transfers', [
                'transfer_no' => 'BT-DUP-DENIED', 'from_account_id' => $account->id,
                'to_account_id' => $other->id, 'transfer_date' => '2027-01-12',
                'currency_id' => $account->currency_id, 'amount' => '35.0000',
                'fee_amount' => '0.0000', 'external_bank_reference' => 'EXT-REF-003',
                'duplicate_override' => true,
                'duplicate_override_reason' => 'Alasan uji otorisasi.',
            ])->assertForbidden();

        $this->assertDatabaseMissing('bank_transfers', ['transfer_no' => 'BT-DUP-DENIED']);
        $this->assertDatabaseCount('bank_transfer_duplicate_override_audits', 0);
    }


    public function test_exact_transfer_signature_returns_duplicate_warning_without_external_reference(): void
    {
        $this->actingAs($this->actor(), 'web');
        $account = $this->account();
        $other = CashBankAccount::query()->create([
            'code' => 'BANK-DUP-04', 'name' => 'Exact Signature Target', 'account_type' => 'bank',
            'currency_id' => $account->currency_id, 'gl_account_id' => $account->gl_account_id,
        ]);
        BankTransfer::query()->create([
            'transfer_no' => 'BT-EXACT-EXISTING', 'from_account_id' => $account->id,
            'to_account_id' => $other->id, 'transfer_date' => '2027-01-13',
            'currency_id' => $account->currency_id, 'amount' => '45.0000',
            'fee_amount' => '2.0000', 'status' => 'draft',
        ]);

        $this->withHeader('Idempotency-Key', 'bank-transfer-exact-signature-01')
            ->postJson('/api/v1/finance/bank-transfers', [
                'transfer_no' => 'BT-EXACT-NEW', 'from_account_id' => $account->id,
                'to_account_id' => $other->id, 'transfer_date' => '2027-01-13',
                'currency_id' => $account->currency_id, 'amount' => '45.0000',
                'fee_amount' => '2.0000',
            ])
            ->assertConflict()
            ->assertJsonPath('code', 'BANK_TRANSFER_POTENTIAL_DUPLICATE')
            ->assertJsonPath('duplicates.0.matched_criteria', [
                'destination_account', 'transfer_date', 'currency', 'principal_amount', 'fee_amount',
            ]);

        $this->assertDatabaseMissing('bank_transfers', ['transfer_no' => 'BT-EXACT-NEW']);
    }

}
