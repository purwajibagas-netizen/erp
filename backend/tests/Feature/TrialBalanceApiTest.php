<?php

namespace Tests\\Feature;

use App\\Models\\ChartOfAccount;
use App\\Models\\FinancialPeriod;
use App\\Models\\FinancialYear;
use App\\Models\\JournalEntry;
use App\\Models\\Permission;
use App\\Models\\Role;
use App\\Models\\User;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Tests\\TestCase;

class TrialBalanceApiTest extends TestCase
{
    use RefreshDatabase;

    private function actor(bool $grant = true): User
    {
        $user = User::create(['name' => 'Trial Balance User', 'email' => 'trial-balance@example.test', 'password' => 'StrongPassword!123']);
        if ($grant) {
            $role = Role::create(['code' => 'TB_VIEWER', 'name' => 'Trial Balance Viewer']);
            $permission = Permission::create(['code' => 'accounting.trial-balance.view', 'name' => 'View trial balance', 'module' => 'accounting']);
            $role->permissions()->attach($permission);
            $user->roles()->attach($role, ['assigned_at' => now()]);
        }
        return $user;
    }

    private function period(): FinancialPeriod
    {
        $year = FinancialYear::query()->create(['name' => 'FY-TB', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31', 'status' => 'open']);
        return FinancialPeriod::query()->create(['financial_year_id' => $year->id, 'period_code' => 'P01', 'start_date' => '2027-01-01', 'end_date' => '2027-01-31', 'status' => 'open']);
    }

    public function test_trial_balance_sums_posted_lines_through_cutoff_and_excludes_drafts(): void
    {
        $this->actingAs($this->actor(), 'web');
        $period = $this->period();
        $cash = ChartOfAccount::query()->create(['account_code' => '1000', 'account_name' => 'Cash', 'account_type' => 'asset', 'normal_balance' => 'debit']);
        $equity = ChartOfAccount::query()->create(['account_code' => '3000', 'account_name' => 'Equity', 'account_type' => 'equity', 'normal_balance' => 'credit']);

        $posted = JournalEntry::query()->create(['journal_no' => 'TB-POSTED', 'period_id' => $period->id, 'journal_date' => '2027-01-10', 'description' => 'Opening balances', 'status' => 'posted', 'posted_at' => now()]);
        $posted->lines()->create(['line_no' => 1, 'account_id' => $cash->id, 'base_debit' => '150.0000', 'base_credit' => '0.0000']);
        $posted->lines()->create(['line_no' => 2, 'account_id' => $equity->id, 'base_debit' => '0.0000', 'base_credit' => '150.0000']);

        $afterCutoff = JournalEntry::query()->create(['journal_no' => 'TB-AFTER', 'period_id' => $period->id, 'journal_date' => '2027-02-01', 'description' => 'After cutoff', 'status' => 'posted', 'posted_at' => now()]);
        $afterCutoff->lines()->create(['line_no' => 1, 'account_id' => $cash->id, 'base_debit' => '999.0000', 'base_credit' => '0.0000']);

        $draft = JournalEntry::query()->create(['journal_no' => 'TB-DRAFT', 'period_id' => $period->id, 'journal_date' => '2027-01-15', 'description' => 'Draft', 'status' => 'draft']);
        $draft->lines()->create(['line_no' => 1, 'account_id' => $cash->id, 'base_debit' => '888.0000', 'base_credit' => '0.0000']);

        $this->getJson('/api/v1/accounting/trial-balance?as_of=2027-01-31')
            ->assertOk()
            ->assertJsonPath('data.totals.debit', '150.0000')
            ->assertJsonPath('data.totals.credit', '150.0000')
            ->assertJsonPath('data.totals.difference', '0.0000')
            ->assertJsonPath('data.accounts.0.debit', '150.0000');
    }

    public function test_trial_balance_requires_permission_and_cutoff_date(): void
    {
        $this->actingAs($this->actor(false), 'web')
            ->getJson('/api/v1/accounting/trial-balance?as_of=2027-01-31')
            ->assertForbidden();
    }
}
