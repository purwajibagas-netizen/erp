<?php

namespace Tests\Feature;

use App\Models\ChartOfAccount;
use App\Models\Permission;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductCategoryAccountMappingApiTest extends TestCase
{
    use RefreshDatabase;

    private function actor(): User
    {
        $user = User::create(['name' => 'Category Mapping Operator', 'email' => 'category-mapping@example.test', 'password' => 'StrongPassword!123']);
        $role = Role::create(['code' => 'CATEGORY_MAPPING_OPERATOR', 'name' => 'Category Mapping Operator']);
        foreach (['accounting.mappings.view', 'accounting.mappings.manage'] as $code) {
            $permission = Permission::create(['code' => $code, 'name' => $code, 'module' => 'accounting']);
            $role->permissions()->attach($permission);
        }
        $user->roles()->attach($role, ['assigned_at' => now()]);

        return $user;
    }

    public function test_category_mapping_must_be_created_as_draft_and_activated_explicitly(): void
    {
        $user = $this->actor();
        $category = ProductCategory::query()->create(['code' => 'RAW-MATERIAL', 'name' => 'Raw Material', 'is_active' => true]);
        $inventory = ChartOfAccount::query()->create(['account_code' => '1141', 'account_name' => 'Raw Material Inventory', 'account_type' => 'ASSET', 'normal_balance' => 'DEBIT', 'is_active' => true]);
        $expense = ChartOfAccount::query()->create(['account_code' => '5120', 'account_name' => 'Material Expense', 'account_type' => 'EXPENSE', 'normal_balance' => 'DEBIT', 'is_active' => true]);

        $response = $this->actingAs($user, 'web')->postJson('/api/v1/accounting/product-category-account-mappings', [
            'category_id' => $category->id,
            'inventory_account_id' => $inventory->id,
            'expense_account_id' => $expense->id,
            'effective_from' => '2026-01-01',
        ]);
        $response->assertCreated()->assertJsonPath('data.status', 'draft');

        $this->postJson('/api/v1/accounting/product-category-account-mappings/'.$response->json('data.id').'/activate')
            ->assertOk()->assertJsonPath('data.status', 'active');
    }

    public function test_category_mapping_rejects_wrong_account_type_and_overlapping_active_period(): void
    {
        $user = $this->actor();
        $category = ProductCategory::query()->create(['code' => 'OFFICE-SUPPLIES', 'name' => 'Office Supplies', 'is_active' => true]);
        $wrongAccount = ChartOfAccount::query()->create(['account_code' => '2111', 'account_name' => 'Accounts Payable', 'account_type' => 'LIABILITY', 'normal_balance' => 'CREDIT', 'is_active' => true]);
        $expense = ChartOfAccount::query()->create(['account_code' => '5260', 'account_name' => 'Office Expense', 'account_type' => 'EXPENSE', 'normal_balance' => 'DEBIT', 'is_active' => true]);

        $this->actingAs($user, 'web')->postJson('/api/v1/accounting/product-category-account-mappings', [
            'category_id' => $category->id, 'inventory_account_id' => $wrongAccount->id,
            'effective_from' => '2026-01-01',
        ])->assertUnprocessable()->assertJsonValidationErrors(['inventory_account_id']);

        $first = $this->postJson('/api/v1/accounting/product-category-account-mappings', [
            'category_id' => $category->id, 'expense_account_id' => $expense->id,
            'effective_from' => '2026-01-01',
        ])->assertCreated();
        $this->postJson('/api/v1/accounting/product-category-account-mappings/'.$first->json('data.id').'/activate')->assertOk();

        $second = $this->postJson('/api/v1/accounting/product-category-account-mappings', [
            'category_id' => $category->id, 'expense_account_id' => $expense->id,
            'effective_from' => '2026-06-01',
        ])->assertCreated();
        $this->postJson('/api/v1/accounting/product-category-account-mappings/'.$second->json('data.id').'/activate')
            ->assertUnprocessable()->assertJsonValidationErrors(['effective_from']);
    }

    public function test_user_without_mapping_permission_cannot_read_category_mappings(): void
    {
        $user = User::create(['name' => 'No Mapping Access', 'email' => 'no-category-mapping@example.test', 'password' => 'StrongPassword!123']);
        $this->actingAs($user, 'web')->getJson('/api/v1/accounting/product-category-account-mappings')->assertForbidden();
    }
}
