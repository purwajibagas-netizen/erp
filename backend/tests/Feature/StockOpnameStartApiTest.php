<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\StockBalance;
use App\Models\StockOpname;
use App\Models\StockOpnameItem;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\StockDimensionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class StockOpnameStartApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_start_snapshots_on_hand_and_transitions_draft_to_counting(): void
    {
        $user = User::create(['name' => 'Cutoff Operator', 'email' => 'cutoff-operator@example.test', 'password' => 'StrongPassword!123']);
        $role = Role::create(['code' => 'CUTOFF_OPERATOR', 'name' => 'Cutoff Operator']);
        $permission = Permission::create(['code' => 'inventory.stock.manage', 'name' => 'Manage stock', 'module' => 'inventory']);
        $role->permissions()->attach($permission);
        $user->roles()->attach($role, ['assigned_at' => now()]);

        $branch = Branch::create(['code' => 'CUT-BR', 'name' => 'Cutoff Branch']);
        $warehouse = Warehouse::create(['branch_id' => $branch->id, 'code' => 'CUT-WH', 'name' => 'Cutoff Warehouse']);
        $user->branchAccess()->attach($branch, ['assigned_at' => now()]);

        $category = ProductCategory::create(['code' => 'CUT-CAT', 'name' => 'Cutoff Category']);
        $unit = Unit::create(['code' => 'CUT-PC', 'name' => 'Pieces', 'unit_type' => 'quantity', 'decimal_places' => 0]);
        $product = Product::create([
            'public_id' => (string) Str::uuid(), 'code' => 'CUT-ITEM', 'name' => 'Cutoff Item',
            'category_id' => $category->id, 'product_type' => 'stock', 'base_unit_id' => $unit->id,
            'tracking_type' => 'none', 'is_stock_item' => true, 'is_purchasable' => true, 'is_sellable' => true,
        ]);

        $dimension = app(StockDimensionService::class)->getOrCreate($warehouse, (int) $product->id, null, (int) $user->id);
        StockBalance::query()->create([
            'stock_dimension_id' => $dimension->id,
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'variant_id' => null,
            'variant_key' => 0,
            'on_hand' => '17.250000',
        ]);

        $opname = StockOpname::query()->create([
            'opname_no' => 'CUT/2026/0001',
            'branch_id' => $branch->id,
            'warehouse_id' => $warehouse->id,
            'count_mode' => 'full',
            'status' => 'draft',
            'created_by' => $user->id,
        ]);
        StockOpnameItem::query()->create([
            'stock_opname_id' => $opname->id,
            'stock_dimension_id' => $dimension->id,
            'cutoff_on_hand' => '0.000000',
            'count_status' => 'pending',
        ]);

        $this->actingAs($user, 'web')->withHeader('Idempotency-Key', 'stock-opname-start-0001')
            ->postJson('/api/v1/inventory/stock-opnames/'.$opname->id.'/start')
            ->assertOk()
            ->assertJsonPath('data.stock_opname.status', 'counting');

        $this->assertDatabaseHas('stock_opnames', [
            'id' => $opname->id,
            'status' => 'counting',
        ]);
        $this->assertDatabaseHas('stock_opname_items', [
            'stock_opname_id' => $opname->id,
            'stock_dimension_id' => $dimension->id,
            'cutoff_on_hand' => '17.250000',
        ]);
        $this->assertNotNull($opname->fresh()->cutoff_at);

        $this->withHeader('Idempotency-Key', 'stock-opname-start-0002')
            ->postJson('/api/v1/inventory/stock-opnames/'.$opname->id.'/start')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
    }
}
