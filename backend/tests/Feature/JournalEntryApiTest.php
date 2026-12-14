<?php

namespace Tests\Feature;

use App\Models\ChartOfAccount;
use App\Models\Currency;
use App\Models\FinancialPeriod;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JournalEntryApiTest extends TestCase
{
    use RefreshDatabase;

    private function actor(array $codes = ['accounting.journals.view', 'accounting.journals.manage']): User
    {
        $user = User::create(['name' => 'Journal Operator', 'email' => 'journal@example.test', 'password' => 'StrongPassword!123']);
        $role = Role::create(['code' => 'JOURNAL_OPERATOR', 'name' => 'Journal Operator']);
        foreach ($codes as $code) {
            $permission = Permission::create(['code' => $code, 'name' => $code, 'module' => 'accounting']);
            $role->permissions()->attach($permission);
        }
        $user->roles()->attach($role, ['assigned_at' => now()]);
        return $user;
    }

    private function setupDraftData(): array
    {
        $currency = Currency::query()->create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 2, 'is_active' => true]);
        $year = \App\Models\FinancialYear::query()->create(['name' => 'FY-2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'status' => 'open']);
        $period = FinancialPeriod::query()->create(['financial_year_id' => $year->id, 'period_code' => '2026-12', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'status' => 'open']);
        $debit = ChartOfAccount::query()->create(['account_code' => '1100', 'account_name' => 'Kas', 'account_type' => 'ASSET', 'normal_balance' => 'DEBIT', 'is_active' => true]);
        $credit = ChartOfAccount::query()->create(['account_code' => '4100', 'account_name' => 'Pendapatan', 'account_type' => 'REVENUE', 'normal_balance' => 'CREDIT', 'is_active' => true]);
        return [$currency, $period, $debit, $credit];
    }

    public function test_authorized_user_can_create_balanced_journal_draft(): void
    {
        $user = $this->actor();
        [$currency, $period, $debit, $credit] = $this->setupDraftData();
        $this->actingAs($user, 'web')->postJson('/api/v1/accounting/journal-entries', [
            'journal_date' => '2026-12-14', 'period_id' => $period->id, 'currency_id' => $currency->id,
            'description' => 'Test draft', 'lines' => [
                ['account_id' => $debit->id, 'debit' => '100.0000', 'credit' => '0'],
                ['account_id' => $credit->id, 'debit' => '0', 'credit' => '100.0000'],
            ],
        ])->assertCreated()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.lines.0.foreign_debit', '100.0000');

        $this->assertDatabaseHas('journal_entries', ['description' => 'Test draft', 'status' => 'draft']);
        $this->assertDatabaseCount('journal_lines', 2);
    }

    public function test_unbalanced_journal_is_rejected(): void
    {
        $user = $this->actor();
        [$currency, $period, $debit, $credit] = $this->setupDraftData();
        $this->actingAs($user, 'web')->postJson('/api/v1/accounting/journal-entries', [
            'journal_date' => '2026-12-14', 'period_id' => $period->id, 'currency_id' => $currency->id,
            'lines' => [
                ['account_id' => $debit->id, 'debit' => '100', 'credit' => '0'],
                ['account_id' => $credit->id, 'debit' => '0', 'credit' => '90'],
            ],
        ])->assertUnprocessable()->assertJsonValidationErrors(['lines']);
        $this->assertDatabaseCount('journal_entries', 0);
    }

    public function test_user_without_journal_view_permission_is_forbidden(): void
    {
        $user = $this->actor([]);
        $this->actingAs($user, 'web')->getJson('/api/v1/accounting/journal-entries')->assertForbidden();
    }
}