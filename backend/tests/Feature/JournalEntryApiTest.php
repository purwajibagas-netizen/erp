<?php

namespace Tests\Feature;

use App\Models\ChartOfAccount;
use App\Models\FinancialPeriod;
use App\Models\FinancialYear;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JournalEntryApiTest extends TestCase
{
    use RefreshDatabase;

    private function actor(): User
    {
        $user = User::create(['name' => 'Accountant', 'email' => 'accountant@example.test', 'password' => 'StrongPassword!123']);
        $role = Role::create(['code' => 'ACCOUNTANT', 'name' => 'Accountant']);
        foreach (['accounting.journals.view', 'accounting.journals.manage', 'accounting.journals.post', 'accounting.journals.reverse'] as $code) {
            $permission = Permission::create(['code' => $code, 'name' => $code, 'module' => 'accounting']);
            $role->permissions()->attach($permission);
        }
        $user->roles()->attach($role, ['assigned_at' => now()]);
        return $user;
    }

    private function period(string $status = 'open'): FinancialPeriod
    {
        $year = FinancialYear::query()->create(['name' => 'FY2027-'.$this->getName(), 'start_date' => '2027-01-01', 'end_date' => '2027-12-31', 'status' => 'open']);
        return FinancialPeriod::query()->create(['financial_year_id' => $year->id, 'period_code' => 'P01', 'start_date' => '2027-01-01', 'end_date' => '2027-01-31', 'status' => $status]);
    }

    private function accounts(): array
    {
        return [
            ChartOfAccount::query()->create(['account_code' => '1000', 'account_name' => 'Cash', 'account_type' => 'asset', 'normal_balance' => 'debit']),
            ChartOfAccount::query()->create(['account_code' => '4000', 'account_name' => 'Revenue', 'account_type' => 'revenue', 'normal_balance' => 'credit']),
        ];
    }

    private function payload(FinancialPeriod $period, array $accounts): array
    {
        return [
            'journal_no' => 'JV-2027-0001', 'period_id' => $period->id, 'journal_date' => '2027-01-15',
            'description' => 'Opening transaction',
            'lines' => [
                ['account_id' => $accounts[0]->id, 'base_debit' => '100.0000', 'base_credit' => '0.0000'],
                ['account_id' => $accounts[1]->id, 'base_debit' => '0.0000', 'base_credit' => '100.0000'],
            ],
        ];
    }

    public function test_journal_can_be_created_as_draft_then_posted_and_reversed(): void
    {
        $this->actingAs($this->actor(), 'web');
        $period = $this->period();
        $accounts = $this->accounts();

        $created = $this->postJson('/api/v1/accounting/journals', $this->payload($period, $accounts))
            ->assertCreated()->assertJsonPath('data.status', 'draft');
        $id = $created->json('data.id');

        $this->postJson("/api/v1/accounting/journals/{$id}/post")
            ->assertOk()->assertJsonPath('data.status', 'posted');

        // A posted journal must not be posted a second time.
        $this->postJson("/api/v1/accounting/journals/{$id}/post")->assertUnprocessable();

        $this->postJson("/api/v1/accounting/journals/{$id}/reverse", [
            'reason' => 'Correction', 'journal_no' => 'JV-2027-0002',
        ])->assertCreated()->assertJsonPath('data.status', 'posted');

        // Only one reversal may be created for an original journal.
        $this->postJson("/api/v1/accounting/journals/{$id}/reverse", [
            'reason' => 'Duplicate correction', 'journal_no' => 'JV-2027-0003',
        ])->assertUnprocessable();

        $this->assertDatabaseHas('journal_reversals', ['original_journal_id' => $id]);
        $this->assertDatabaseHas('journal_entries', ['id' => $id, 'status' => 'posted']);
    }

    public function test_posting_rejects_unbalanced_journal_and_closed_period(): void
    {
        $this->actingAs($this->actor(), 'web');
        $period = $this->period();
        $accounts = $this->accounts();
        $payload = $this->payload($period, $accounts);
        $payload['lines'][1]['base_credit'] = '99.0000';
        $created = $this->postJson('/api/v1/accounting/journals', $payload)->assertCreated();
        $this->postJson('/api/v1/accounting/journals/'.$created->json('data.id').'/post')->assertUnprocessable();

        $closed = $this->period('closed');
        $payload = $this->payload($closed, $accounts);
        $payload['journal_no'] = 'JV-2027-0003';
        $this->postJson('/api/v1/accounting/journals', $payload)->assertUnprocessable();
    }

    public function test_journal_endpoints_require_permissions(): void
    {
        $user = User::create(['name' => 'No access', 'email' => 'noaccess@example.test', 'password' => 'StrongPassword!123']);
        $this->actingAs($user, 'web')->getJson('/api/v1/accounting/journals')->assertForbidden();
    }
}
