<?php

namespace Tests\Feature;

use App\Models\ChartOfAccount;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChartOfAccountApiTest extends TestCase
{
    use RefreshDatabase;

    private function actor(array $permissions = ['accounting.coa.view', 'accounting.coa.manage']): User
    {
        $user = User::create([
            'name' => 'Accounting Operator',
            'email' => 'accounting@example.test',
            'password' => 'StrongPassword!123',
        ]);
        $role = Role::create(['code' => 'ACCOUNTING_OPERATOR', 'name' => 'Accounting Operator']);

        foreach ($permissions as $code) {
            $permission = Permission::create(['code' => $code, 'name' => $code, 'module' => 'accounting']);
            $role->permissions()->attach($permission);
        }

        $user->roles()->attach($role, ['assigned_at' => now()]);

        return $user;
    }

    public function test_chart_of_accounts_can_be_created_listed_and_updated(): void
    {
        $this->actingAs($this->actor(), 'web');

        $parent = $this->postJson('/api/v1/accounting/chart-of-accounts', [
            'account_code' => '1000',
            'account_name' => 'Assets',
            'account_type' => 'asset',
            'normal_balance' => 'debit',
            'is_control_account' => true,
        ])->assertCreated()->assertJsonPath('data.account_code', '1000');

        $child = $this->postJson('/api/v1/accounting/chart-of-accounts', [
            'account_code' => '1100',
            'account_name' => 'Cash',
            'parent_id' => $parent->json('data.id'),
            'account_type' => 'asset',
            'normal_balance' => 'debit',
        ])->assertCreated()->assertJsonPath('data.parent_id', $parent->json('data.id'));

        $this->getJson('/api/v1/accounting/chart-of-accounts')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->patchJson('/api/v1/accounting/chart-of-accounts/'.$child->json('data.id'), [
            'account_name' => 'Cash and Cash Equivalents',
        ])->assertOk()->assertJsonPath('data.account_name', 'Cash and Cash Equivalents');
    }

    public function test_chart_of_accounts_rejects_duplicate_codes_and_hierarchy_cycles(): void
    {
        $this->actingAs($this->actor(), 'web');
        $parent = ChartOfAccount::query()->create([
            'account_code' => '2000',
            'account_name' => 'Liabilities',
            'account_type' => 'liability',
            'normal_balance' => 'credit',
        ]);
        $child = ChartOfAccount::query()->create([
            'account_code' => '2100',
            'account_name' => 'Payables',
            'parent_id' => $parent->id,
            'account_type' => 'liability',
            'normal_balance' => 'credit',
        ]);

        $this->postJson('/api/v1/accounting/chart-of-accounts', [
            'account_code' => '2000',
            'account_name' => 'Duplicate',
            'account_type' => 'liability',
            'normal_balance' => 'credit',
        ])->assertUnprocessable();

        $this->patchJson('/api/v1/accounting/chart-of-accounts/'.$parent->id, [
            'parent_id' => $child->id,
        ])->assertUnprocessable();
    }

    public function test_chart_of_accounts_search_matches_account_code_or_name(): void
    {
        $this->actingAs($this->actor(), 'web');

        ChartOfAccount::query()->create([
            'account_code' => '1000',
            'account_name' => 'Cash and Cash Equivalents',
            'account_type' => 'asset',
            'normal_balance' => 'debit',
        ]);
        ChartOfAccount::query()->create([
            'account_code' => '2000',
            'account_name' => 'Trade Payables',
            'account_type' => 'liability',
            'normal_balance' => 'credit',
        ]);

        $this->getJson('/api/v1/accounting/chart-of-accounts?search=Cash')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.account_code', '1000');

        $this->getJson('/api/v1/accounting/chart-of-accounts?search=2000')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.account_name', 'Trade Payables');
    }

    public function test_chart_of_accounts_search_rejects_input_longer_than_one_hundred_characters(): void
    {
        $this->actingAs($this->actor(), 'web');

        $this->getJson('/api/v1/accounting/chart-of-accounts?search='.str_repeat('a', 101))
            ->assertUnprocessable();
    }

    public function test_chart_of_accounts_requires_view_and_manage_permissions(): void
    {
        $user = $this->actor([]);
        $this->actingAs($user, 'web')
            ->getJson('/api/v1/accounting/chart-of-accounts')
            ->assertForbidden();
    }
}
