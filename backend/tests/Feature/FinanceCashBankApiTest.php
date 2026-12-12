<?php

namespace Tests\Feature;

use App\Models\BankReconciliation;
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

    private function actor(): User
    {
        $user = User::create(['name' => 'Treasury Operator', 'email' => 'treasury@example.test', 'password' => 'StrongPassword!123']);
        $role = Role::create(['code' => 'TREASURY', 'name' => 'Treasury']);
        foreach (['finance.cash-bank.view', 'finance.cash-bank.manage', 'finance.bank-reconciliation.view', 'finance.bank-reconciliation.manage'] as $code) {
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
            'amount' => '100.0000', 'base_amount' => '100.0000', 'status' => 'recorded',
        ])->assertCreated();
        $this->postJson('/api/v1/finance/bank-transfers', [
            'transfer_no' => 'BT-0001', 'from_account_id' => $account->id, 'to_account_id' => $other->id,
            'transfer_date' => '2027-01-11', 'currency_id' => $account->currency_id,
            'amount' => '20.0000', 'fee_amount' => '0.0000', 'status' => 'draft',
        ])->assertCreated();
        $created = $this->postJson('/api/v1/finance/bank-reconciliations', [
            'account_id' => $account->id, 'statement_start' => '2027-01-01', 'statement_end' => '2027-01-31',
            'opening_balance' => '0.0000', 'closing_balance' => '100.0000', 'status' => 'draft',
            'lines' => [['statement_date' => '2027-01-10', 'statement_ref' => 'STMT-1', 'statement_amount' => '100.0000', 'match_status' => 'unmatched']],
        ])->assertCreated();
        $this->getJson('/api/v1/finance/bank-reconciliations')->assertOk()->assertJsonCount(1, 'data');
        $this->assertDatabaseHas('bank_reconciliation_lines', ['reconciliation_id' => $created->json('data.id'), 'match_status' => 'unmatched']);
    }

    public function test_cash_bank_api_requires_permissions(): void
    {
        $user = User::create(['name' => 'No access', 'email' => 'noaccess@example.test', 'password' => 'StrongPassword!123']);
        $this->actingAs($user, 'web')->getJson('/api/v1/finance/cash-bank/accounts')->assertForbidden();
    }
}
