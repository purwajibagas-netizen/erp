<?php

namespace Tests\Feature;

use App\Models\ChartOfAccount;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChartOfAccountsApiTest extends TestCase
{
    use RefreshDatabase;

    private function actor(array $codes = ['accounting.coa.view', 'accounting.coa.manage']): User
    {
        $user = User::create([
            'name' => 'Accounting Operator',
            'email' => 'accounting@example.test',
            'password' => 'StrongPassword!123',
        ]);
        $role = Role::create(['code' => 'ACCOUNTING_OPERATOR', 'name' => 'Accounting Operator']);

        foreach ($codes as $code) {
            $permission = Permission::create(['code' => $code, 'name' => $code, 'module' => 'accounting']);
            $role->permissions()->attach($permission);
        }

        $user->roles()->attach($role, ['assigned_at' => now()]);

        return $user;
    }

    public function test_user_with_view_permission_can_list_chart_of_accounts(): void
    {
        $user = $this->actor(['accounting.coa.view']);
        ChartOfAccount::query()->create([
            'account_code' => '1000',
            'account_name' => 'Aset',
            'account_type' => 'ASSET',
            'normal_balance' => 'DEBIT',
        ]);

        $this->actingAs($user, 'web')
            ->getJson('/api/v1/accounting/chart-of-accounts')
            ->assertOk()
            ->assertJsonPath('data.0.account_code', '1000')
            ->assertJsonPath('data.0.children_count', 0);
    }

    public function test_user_without_view_permission_is_forbidden(): void
    {
        $user = $this->actor([]);

        $this->actingAs($user, 'web')
            ->getJson('/api/v1/accounting/chart-of-accounts')
            ->assertForbidden();
    }

    public function test_manage_permission_can_create_account_and_duplicate_code_is_rejected(): void
    {
        $user = $this->actor();

        $payload = [
            'account_code' => '1100',
            'account_name' => 'Kas',
            'account_type' => 'ASSET',
            'normal_balance' => 'DEBIT',
            'is_control_account' => true,
        ];

        $this->actingAs($user, 'web')
            ->postJson('/api/v1/accounting/chart-of-accounts', $payload)
            ->assertCreated()
            ->assertJsonPath('data.account_code', '1100');

        $this->postJson('/api/v1/accounting/chart-of-accounts', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['account_code']);
    }

    public function test_account_hierarchy_rejects_self_parent_and_descendant_cycle(): void
    {
        $user = $this->actor();
        $parent = ChartOfAccount::query()->create([
            'account_code' => '1000',
            'account_name' => 'Aset',
            'account_type' => 'ASSET',
            'normal_balance' => 'DEBIT',
        ]);
        $child = ChartOfAccount::query()->create([
            'account_code' => '1100',
            'account_name' => 'Kas',
            'parent_id' => $parent->id,
            'account_type' => 'ASSET',
            'normal_balance' => 'DEBIT',
        ]);

        $this->actingAs($user, 'web')
            ->patchJson('/api/v1/accounting/chart-of-accounts/'.$parent->id, ['parent_id' => $child->id])
            ->assertUnprocessable();

        $this->patchJson('/api/v1/accounting/chart-of-accounts/'.$parent->id, ['parent_id' => $parent->id])
            ->assertUnprocessable();
    }

    public function test_hierarchy_mutex_is_seeded_and_parent_account_can_be_created(): void
    {
        $user = $this->actor();
        $parent = ChartOfAccount::query()->create([
            'account_code' => '1000',
            'account_name' => 'Aset',
            'account_type' => 'ASSET',
            'normal_balance' => 'DEBIT',
        ]);

        $this->assertDatabaseHas('chart_of_account_hierarchy_locks', [
            'id' => 1,
            'lock_name' => 'chart_of_accounts_parent_tree',
        ]);

        $this->actingAs($user, 'web')
            ->postJson('/api/v1/accounting/chart-of-accounts', [
                'account_code' => '1100',
                'account_name' => 'Kas',
                'parent_id' => $parent->id,
                'account_type' => 'ASSET',
                'normal_balance' => 'DEBIT',
            ])
            ->assertCreated()
            ->assertJsonPath('data.parent_id', $parent->id);

        $this->assertDatabaseHas('chart_of_accounts', [
            'account_code' => '1100',
            'parent_id' => $parent->id,
        ]);
    }

    public function test_parent_can_be_cleared_without_creating_a_hierarchy_cycle(): void
    {
        $user = $this->actor();
        $parent = ChartOfAccount::query()->create([
            'account_code' => '1000',
            'account_name' => 'Aset',
            'account_type' => 'ASSET',
            'normal_balance' => 'DEBIT',
        ]);
        $child = ChartOfAccount::query()->create([
            'account_code' => '1100',
            'account_name' => 'Kas',
            'parent_id' => $parent->id,
            'account_type' => 'ASSET',
            'normal_balance' => 'DEBIT',
        ]);

        $this->actingAs($user, 'web')
            ->patchJson('/api/v1/accounting/chart-of-accounts/'.$child->id, ['parent_id' => null])
            ->assertOk()
            ->assertJsonPath('data.parent_id', null);

        $this->assertDatabaseHas('chart_of_accounts', [
            'id' => $child->id,
            'parent_id' => null,
        ]);
    }

    public function test_unknown_account_class_and_normal_balance_are_rejected(): void
    {
        $user = $this->actor();

        $this->actingAs($user, 'web')
            ->postJson('/api/v1/accounting/chart-of-accounts', [
                'account_code' => 'X-001',
                'account_name' => 'Invalid',
                'account_type' => 'OTHER',
                'normal_balance' => 'SIDEWAYS',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['account_type', 'normal_balance']);
    }

    public function test_cash_bank_classification_is_limited_to_debit_asset_accounts(): void
    {
        $user = $this->actor();
        $this->actingAs($user, 'web')
            ->postJson('/api/v1/accounting/chart-of-accounts', [
                'account_code' => '1110', 'account_name' => 'Kas Kecil',
                'account_type' => 'ASSET', 'normal_balance' => 'DEBIT', 'cash_bank_type' => 'CASH',
            ])
            ->assertCreated()
            ->assertJsonPath('data.cash_bank_type', 'CASH');

        $this->postJson('/api/v1/accounting/chart-of-accounts', [
            'account_code' => '2110', 'account_name' => 'Kas Tidak Valid',
            'account_type' => 'LIABILITY', 'normal_balance' => 'CREDIT', 'cash_bank_type' => 'BANK',
        ])->assertStatus(422);
    }
}
