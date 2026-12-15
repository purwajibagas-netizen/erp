<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockOpnameDraftApiTest extends TestCase
{
    use RefreshDatabase;

    private function makeInventoryManager(): array
    {
        $user = User::create([
            'name' => 'Opname Manager',
            'email' => 'opname-manager@example.test',
            'password' => 'StrongPassword!123',
        ]);
        $role = Role::create(['code' => 'OPNAME_MANAGER', 'name' => 'Opname Manager']);
        $permission = Permission::create([
            'code' => 'inventory.stock.manage',
            'name' => 'Manage inventory stock',
            'module' => 'inventory',
        ]);
        $role->permissions()->attach($permission);
        $user->roles()->attach($role, ['assigned_at' => now()]);

        $branch = Branch::create(['code' => 'OP-DRAFT', 'name' => 'Opname Draft Branch']);
        $warehouse = Warehouse::create([
            'branch_id' => $branch->id,
            'code' => 'OP-DRAFT-WH',
            'name' => 'Opname Draft Warehouse',
        ]);
        $user->branchAccess()->attach($branch, ['assigned_at' => now()]);

        return [$user, $warehouse];
    }

    public function test_cycle_count_requires_an_explicit_dimension_scope(): void
    {
        [$user, $warehouse] = $this->makeInventoryManager();

        $this->actingAs($user, 'web')
            ->postJson('/api/v1/inventory/stock-opnames', [
                'warehouse_id' => $warehouse->id,
                'count_mode' => 'cycle',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['dimension_ids']);
    }

    public function test_full_count_rejects_a_client_supplied_dimension_scope(): void
    {
        [$user, $warehouse] = $this->makeInventoryManager();

        $this->actingAs($user, 'web')
            ->postJson('/api/v1/inventory/stock-opnames', [
                'warehouse_id' => $warehouse->id,
                'count_mode' => 'full',
                'dimension_ids' => [1],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['dimension_ids']);
    }
}
