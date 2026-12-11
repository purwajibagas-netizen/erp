<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryStockApiTest extends TestCase
{
    use RefreshDatabase;

    private function setupInventoryActor(array $permissions = ['inventory.stock.view', 'inventory.stock.manage']): array
    {
        $user = User::create(['name' => 'Inventory Operator', 'email' => 'inventory@example.test', 'password' => 'StrongPassword!123']);
        $role = Role::create(['code' => 'INVENTORY_OPERATOR', 'name' => 'Inventory Operator']);
        foreach ($permissions as $code) {
            $permission = Permission::create(['code' => $code, 'name' => $code, 'module' => 'inventory']);
            $role->permissions()->attach($permission);
        }
        $user->roles()->attach($role, ['assigned_at' => now()]);

        $branch = Branch::create(['code' => 'JKT', 'name' => 'Jakarta']);
        $warehouse = Warehouse::create(['branch_id' => $branch->id, 'code' => 'MAIN', 'name' => 'Gudang Utama']);
        $category = ProductCategory::create(['code' => 'GENERAL', 'name' => 'General']);
        $unit = Unit::create(['code' => 'PCS', 'name' => 'Pieces', 'unit_type' => 'quantity', 'decimal_places' => 0]);
        $product = Product::create([
            'public_id' => (string) \Illuminate\Support\Str::uuid(), 'code' => 'ITEM-001', 'name' => 'Item 001',
            'category_id' => $category->id, 'product_type' => 'stock', 'base_unit_id' => $unit->id,
            'tracking_type' => 'none', 'is_stock_item' => true, 'is_purchasable' => true, 'is_sellable' => true,
        ]);
        $user->warehouseAccess()->attach($warehouse);

        return compact('user', 'branch', 'warehouse', 'product');
    }

    public function test_adjustment_in_and_out_update_balance_and_append_ledger(): void
    {
        $refs = $this->setupInventoryActor();
        $this->actingAs($refs['user'], 'web')->withHeader('Idempotency-Key', 'inventory-in-0001')
            ->postJson('/api/v1/inventory/adjustments', [
                'warehouse_id' => $refs['warehouse']->id, 'product_id' => $refs['product']->id,
                'direction' => 'in', 'quantity' => '10.500000', 'reason' => 'Saldo awal hasil opname',
            ])->assertCreated()->assertJsonPath('data.stock_movement.movement_type', 'adjustment_in');

        $this->withHeader('Idempotency-Key', 'inventory-out-0001')
            ->postJson('/api/v1/inventory/adjustments', [
                'warehouse_id' => $refs['warehouse']->id, 'product_id' => $refs['product']->id,
                'direction' => 'out', 'quantity' => '3.250000', 'reason' => 'Koreksi stok opname',
            ])->assertCreated();

        $this->assertDatabaseHas('stock_balances', ['warehouse_id' => $refs['warehouse']->id, 'product_id' => $refs['product']->id, 'on_hand' => '7.250000']);
        $this->assertDatabaseCount('stock_ledger', 2);
        $this->assertDatabaseHas('stock_ledger', ['movement_type' => 'adjustment_out', 'quantity_delta' => '-3.250000']);
    }

    public function test_stock_cannot_be_adjusted_below_zero(): void
    {
        $refs = $this->setupInventoryActor();
        $this->actingAs($refs['user'], 'web')->withHeader('Idempotency-Key', 'inventory-negative-0001')
            ->postJson('/api/v1/inventory/adjustments', [
                'warehouse_id' => $refs['warehouse']->id, 'product_id' => $refs['product']->id,
                'direction' => 'out', 'quantity' => '1.000000', 'reason' => 'Invalid issue',
            ])->assertUnprocessable();

        $this->assertDatabaseCount('stock_ledger', 0);
        $this->assertDatabaseHas('stock_balances', ['warehouse_id' => $refs['warehouse']->id, 'product_id' => $refs['product']->id, 'on_hand' => '0.000000']);
    }

    public function test_inventory_endpoints_enforce_warehouse_scope_and_permissions(): void
    {
        $refs = $this->setupInventoryActor(['inventory.stock.view']);
        $this->actingAs($refs['user'], 'web')->getJson('/api/v1/inventory/balances')->assertOk();
        $this->postJson('/api/v1/inventory/adjustments', [
            'warehouse_id' => $refs['warehouse']->id, 'product_id' => $refs['product']->id,
            'direction' => 'in', 'quantity' => '1.000000', 'reason' => 'Not allowed',
        ])->assertForbidden();

        $other = User::create(['name' => 'Other', 'email' => 'other-inventory@example.test', 'password' => 'StrongPassword!123']);
        $role = Role::create(['code' => 'OTHER_INVENTORY', 'name' => 'Other Inventory']);
        $role->permissions()->attach(Permission::where('code', 'inventory.stock.view')->first());
        $other->roles()->attach($role, ['assigned_at' => now()]);
        $this->app['auth']->forgetGuards();
        $this->actingAs($other, 'web')->getJson('/api/v1/inventory/balances')->assertOk()->assertJsonCount(0, 'data.data');
    }
}
