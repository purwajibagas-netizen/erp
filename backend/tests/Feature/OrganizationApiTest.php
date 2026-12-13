<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Currency;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizationApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_create_company_profile_branch_and_warehouse(): void
    {
        $user = User::create([
            'name' => 'System Admin',
            'email' => 'root@example.test',
            'password' => 'StrongPassword!123',
        ]);
        $role = Role::create([
            'code' => 'SUPER_ADMIN',
            'name' => 'Super Administrator',
            'is_system' => true,
            'is_super_admin' => true,
        ]);
        $user->roles()->attach($role, ['assigned_at' => now()]);
        $currency = Currency::create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 0]);

        $this->actingAs($user, 'web')->putJson('/api/v1/organization/profile', [
            'legal_name' => 'PT Contoh ERP',
            'base_currency_id' => $currency->id,
            'timezone' => 'Asia/Jakarta',
        ])->assertOk()->assertJsonPath('data.profile.legal_name', 'PT Contoh ERP');

        $branchResponse = $this->postJson('/api/v1/organization/branches', [
            'code' => 'JKT',
            'name' => 'Jakarta',
        ])->assertCreated()->assertJsonPath('data.branch.code', 'JKT');

        $branchId = $branchResponse->json('data.branch.id');

        $this->postJson('/api/v1/organization/warehouses', [
            'branch_id' => $branchId,
            'code' => 'MAIN',
            'name' => 'Gudang Utama',
        ])->assertCreated()->assertJsonPath('data.warehouse.code', 'MAIN');

        $this->assertDatabaseHas('company_profile', ['legal_name' => 'PT Contoh ERP']);
        $this->assertDatabaseHas('warehouses', ['branch_id' => $branchId, 'code' => 'MAIN', 'name' => 'Gudang Utama']);
    }

    public function test_branch_operator_only_sees_assigned_branch_and_its_warehouses(): void
    {
        $user = User::create([
            'name' => 'Branch Operator',
            'email' => 'operator@example.test',
            'password' => 'StrongPassword!123',
        ]);
        $role = Role::create(['code' => 'BRANCH_OPERATOR', 'name' => 'Branch Operator']);
        $permission = Permission::create([
            'code' => 'organization.branches.view',
            'name' => 'View branches',
            'module' => 'organization',
        ]);
        $warehousePermission = Permission::create([
            'code' => 'organization.warehouses.view',
            'name' => 'View warehouses',
            'module' => 'organization',
        ]);
        $role->permissions()->attach([$permission->id, $warehousePermission->id]);
        $user->roles()->attach($role, ['assigned_at' => now()]);

        $visibleBranch = Branch::create(['code' => 'JKT', 'name' => 'Jakarta']);
        $hiddenBranch = Branch::create(['code' => 'SBY', 'name' => 'Surabaya']);
        $visibleWarehouse = Warehouse::create([
            'branch_id' => $visibleBranch->id,
            'code' => 'MAIN',
            'name' => 'Jakarta Main',
        ]);
        Warehouse::create([
            'branch_id' => $hiddenBranch->id,
            'code' => 'MAIN',
            'name' => 'Surabaya Main',
        ]);
        $user->branchAccess()->attach($visibleBranch);

        $this->actingAs($user, 'web')
            ->getJson('/api/v1/organization/branches')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $visibleBranch->id);

        $this->getJson('/api/v1/organization/warehouses')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $visibleWarehouse->id);
    }

    public function test_user_without_required_permission_cannot_read_organization_data(): void
    {
        $user = User::create([
            'name' => 'Readless User',
            'email' => 'restricted@example.test',
            'password' => 'StrongPassword!123',
        ]);

        $this->actingAs($user, 'web')
            ->getJson('/api/v1/organization/branches')
            ->assertForbidden();
    }

    public function test_warehouse_access_can_be_granted_without_full_branch_access(): void
    {
        $user = User::create([
            'name' => 'Warehouse Operator',
            'email' => 'warehouse@example.test',
            'password' => 'StrongPassword!123',
        ]);
        $role = Role::create(['code' => 'WAREHOUSE_OPERATOR', 'name' => 'Warehouse Operator']);
        $permission = Permission::create([
            'code' => 'organization.warehouses.view',
            'name' => 'View warehouses',
            'module' => 'organization',
        ]);
        $role->permissions()->attach($permission);
        $user->roles()->attach($role, ['assigned_at' => now()]);

        $branch = Branch::create(['code' => 'JKT', 'name' => 'Jakarta']);
        $warehouse = Warehouse::create([
            'branch_id' => $branch->id,
            'code' => 'MAIN',
            'name' => 'Jakarta Main',
        ]);
        $user->warehouseAccess()->attach($warehouse);

        $this->actingAs($user, 'web')
            ->getJson('/api/v1/organization/warehouses')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $warehouse->id);
    }

    public function test_financial_year_and_period_date_ranges_reject_overlaps(): void
    {
        $user = User::create([
            'name' => 'System Admin',
            'email' => 'financial-admin@example.test',
            'password' => 'StrongPassword!123',
        ]);
        $role = Role::create([
            'code' => 'SUPER_ADMIN',
            'name' => 'Super Administrator',
            'is_system' => true,
            'is_super_admin' => true,
        ]);
        $user->roles()->attach($role, ['assigned_at' => now()]);

        $this->actingAs($user, 'web')
            ->postJson('/api/v1/organization/financial-years', [
                'name' => 'FY 2027',
                'start_date' => '2027-01-01',
                'end_date' => '2027-12-31',
            ])->assertCreated();

        $this->postJson('/api/v1/organization/financial-years', [
            'name' => 'FY 2027 Overlap',
            'start_date' => '2027-06-01',
            'end_date' => '2028-05-31',
        ])->assertUnprocessable()->assertJsonValidationErrors('start_date');

        $yearId = \\App\\Models\\FinancialYear::query()->where('name', 'FY 2027')->value('id');

        $this->postJson("/api/v1/organization/financial-years/{$yearId}/periods", [
            'period_code' => '2027-01',
            'start_date' => '2027-01-01',
            'end_date' => '2027-01-31',
        ])->assertCreated();

        $this->postJson("/api/v1/organization/financial-years/{$yearId}/periods", [
            'period_code' => '2027-01B',
            'start_date' => '2027-01-15',
            'end_date' => '2027-02-15',
        ])->assertUnprocessable()->assertJsonValidationErrors('start_date');
    }

}
