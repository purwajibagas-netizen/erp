<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\StockBalance;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class StockReservationProtectionTest extends TestCase
{
    use RefreshDatabase;

    private function createStockBalance(Warehouse $warehouse, Product $product, int $actorId, string $onHand, string $reserved = '0.000000', string $inTransit = '0.000000'): StockBalance
    {
        $dimension = app(\App\Services\Inventory\StockDimensionService::class)->getOrCreate(
            $warehouse,
            (int) $product->id,
            null,
            $actorId,
        );

        return StockBalance::query()->create([
            'stock_dimension_id' => $dimension->id,
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'variant_id' => null,
            'variant_key' => 0,
            'on_hand' => $onHand,
            'reserved_quantity' => $reserved,
            'qty_in_transit' => $inTransit,
        ]);
    }


    public function test_manual_issue_cannot_reduce_on_hand_below_reserved_quantity(): void
    {
        $user = User::create(['name' => 'Stock Manager', 'email' => 'stock-manager@example.test', 'password' => 'StrongPassword!123']);
        $role = Role::create(['code' => 'STOCK-MANAGER', 'name' => 'Stock Manager']);
        $permission = Permission::create(['code' => 'inventory.stock.manage', 'name' => 'Manage stock', 'module' => 'inventory']);
        $role->permissions()->attach($permission);
        $user->roles()->attach($role, ['assigned_at' => now()]);

        $branch = Branch::create(['code' => 'LOCK', 'name' => 'Lock Branch']);
        $warehouse = Warehouse::create(['branch_id' => $branch->id, 'code' => 'LOCK-WH', 'name' => 'Lock Warehouse']);
        $category = ProductCategory::create(['code' => 'LOCK-CAT', 'name' => 'Lock Category']);
        $unit = Unit::create(['code' => 'LOCK-PCS', 'name' => 'Pieces', 'unit_type' => 'quantity', 'decimal_places' => 0]);
        $product = Product::create([
            'public_id' => (string) Str::uuid(), 'code' => 'LOCK-ITEM', 'name' => 'Locked Item',
            'category_id' => $category->id, 'product_type' => 'stock', 'base_unit_id' => $unit->id,
            'tracking_type' => 'none', 'is_stock_item' => true, 'is_purchasable' => true, 'is_sellable' => true,
        ]);
        $user->warehouseAccess()->attach($warehouse);
        $balance = $this->createStockBalance($warehouse, $product, $user->id, '5.000000', '5.000000');

        $this->actingAs($user, 'web')
            ->withHeader('Idempotency-Key', 'reserved-stock-issue-001')
            ->postJson('/api/v1/inventory/adjustments', [
                'warehouse_id' => $warehouse->id,
                'product_id' => $product->id,
                'direction' => 'out',
                'quantity' => '1.000000',
                'reason' => 'Attempt to issue reserved stock',
            ])->assertUnprocessable();

        $this->assertDatabaseHas('stock_balances', [
            'id' => $balance->id,
            'on_hand' => '5.000000',
            'reserved_quantity' => '5.000000',
        ]);
        $this->assertDatabaseCount('stock_ledger', 0);
    }
}
