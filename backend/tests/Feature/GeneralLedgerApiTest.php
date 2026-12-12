<?php
namespace Tests\Feature;
use App\Models\ChartOfAccount;
use App\Models\FinancialPeriod;
use App\Models\FinancialYear;
use App\Models\JournalEntry;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class GeneralLedgerApiTest extends TestCase
{
    use RefreshDatabase;
    private function actor(bool $grant = true): User
    {
        $user = User::create(['name' => 'Ledger User', 'email' => 'ledger@example.test', 'password' => 'StrongPassword!123']);
        if ($grant) {
            $role = Role::create(['code' => 'LEDGER_VIEWER', 'name' => 'Ledger Viewer']);
            $permission = Permission::create(['code' => 'accounting.ledger.view', 'name' => 'View ledger', 'module' => 'accounting']);
            $role->permissions()->attach($permission);
            $user->roles()->attach($role, ['assigned_at' => now()]);
        }
        return $user;
    }
    private function period(): FinancialPeriod
    {
        $year = FinancialYear::query()->create(['name' => 'FY-LEDGER', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31', 'status' => 'open']);
        return FinancialPeriod::query()->create(['financial_year_id' => $year->id, 'period_code' => 'P01', 'start_date' => '2027-01-01', 'end_date' => '2027-01-31', 'status' => 'open']);
    }
    public function test_general_ledger_returns_only_posted_entries_and_calculates_opening_and_period_totals(): void
    {
        $this->actingAs($this->actor(), 'web');
        $period = $this->period();
        $account = ChartOfAccount::query()->create(['account_code' => '1000', 'account_name' => 'Cash', 'account_type' => 'asset', 'normal_balance' => 'debit']);
        $opening = JournalEntry::query()->create(['journal_no' => 'JV-OPEN', 'period_id' => $period->id, 'journal_date' => '2027-01-05', 'description' => 'Opening', 'status' => 'posted', 'posted_at' => now()]);
        $opening->lines()->create(['line_no' => 1, 'account_id' => $account->id, 'base_debit' => '100.0000', 'base_credit' => '0.0000']);
        $current = JournalEntry::query()->create(['journal_no' => 'JV-CURRENT', 'period_id' => $period->id, 'journal_date' => '2027-01-20', 'description' => 'Cash movement', 'status' => 'posted', 'posted_at' => now()]);
        $current->lines()->create(['line_no' => 1, 'account_id' => $account->id, 'base_debit' => '25.0000', 'base_credit' => '0.0000']);
        $draft = JournalEntry::query()->create(['journal_no' => 'JV-DRAFT', 'period_id' => $period->id, 'journal_date' => '2027-01-25', 'description' => 'Draft', 'status' => 'draft']);
        $draft->lines()->create(['line_no' => 1, 'account_id' => $account->id, 'base_debit' => '900.0000', 'base_credit' => '0.0000']);
        $this->getJson('/api/v1/accounting/general-ledger?account_id='.$account->id.'&date_from=2027-01-10&date_to=2027-01-31')
            ->assertOk()->assertJsonPath('data.opening.debit', '100.0000')
            ->assertJsonPath('data.period_totals.debit', '25.0000')->assertJsonPath('data.net_movement', '25.0000')
            ->assertJsonCount(1, 'data.entries')->assertJsonPath('data.entries.0.journal_no', 'JV-CURRENT');
    }
    public function test_general_ledger_requires_permission_and_account_filter(): void
    {
        $this->actingAs($this->actor(false), 'web')->getJson('/api/v1/accounting/general-ledger?account_id=1')->assertForbidden();
    }
}
