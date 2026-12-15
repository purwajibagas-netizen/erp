<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Permission;
use App\Models\Role;
use App\Models\StockOpname;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockOpnameReadApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_stock_opname_list_and_detail_are_limited_to_accessible_warehouses(): void
    {
        $user = User::create([
            'name' => 'Opname Viewer',
            'email' => 'opname-viewer@example.test',
            'password' => 'StrongPassword!123',
        ]);
        $role = Role::create(['code' => 'OPNAME_VIEWER', 'name' => 'Opname Viewer']);
        $permission = Permission::create([
            'code' => 'inventory.stock.view',
            'name' => 'View inventory stock',
            'module' => 'inventory',
        ]);
        $role->permissions()->attach($permission);
        $user->roles()->attach($role, ['assigned_at' => now()]);

        $branchA = Branch::create(['code' => 'OP-A', 'name' => 'Opname Branch A']);
        $branchB = Branch::create(['code' => 'OP-B', 'name' => 'Opname Branch B']);
        $warehouseA = Warehouse::create(['branch_id' => $branchA->id, 'code' => 'OP-WH-A', 'name' => 'Opname Warehouse A']);
        $warehouseB = Warehouse::create(['branch_id' => $branchB->id, 'code' => 'OP-WH-B', 'name' => 'Opname Warehouse B']);
        $user->branchAccess()->attach($branchA, ['assigned_at' => now()]);

        $visible = StockOpname::query()->create([
            'opname_no' => 'OP/2026/0001',
            'branch_id' => $branchA->id,
            'warehouse_id' => $warehouseA->id,
            'count_mode' => 'full',
            'status' => 'draft',
            'created_by' => $user->id,
        ]);
        $hidden = StockOpname::query()->create([
            'opname_no' => 'OP/2026/0002',
            'branch_id' => $branchB->id,
            'warehouse_id' => $warehouseB->id,
            'count_mode' => 'cycle',
            'status' => 'draft',
            'created_by' => $user->id,
        ]);

        $this->actingAs($user, 'web')
            ->getJson('/api/v1/inventory/stock-opnames')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $visible->id);

        $this->getJson('/api/v1/inventory/stock-opnames/'.$visible->id)->assertOk();
        $this->getJson('/api/v1/inventory/stock-opnames/'.$hidden->id)->assertForbidden();
    }
}
