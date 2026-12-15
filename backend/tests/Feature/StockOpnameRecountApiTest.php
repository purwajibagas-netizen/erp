<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Services\Inventory\StockDimensionService;
use App\Models\Role;
use App\Models\StockOpname;
use App\Models\StockOpnameItem;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class StockOpnameRecountApiTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $counter = User::create(['name' => 'Initial Counter', 'email' => 'counter-recount@example.test', 'password' => 'StrongPassword!123']);
        $recounter = User::create(['name' => 'Independent Re-counter', 'email' => 'recounter@example.test', 'password' => 'StrongPassword!123']);
        $role = Role::create(['code' => 'RECOUNT_TEST', 'name' => 'Recount Test']);
        $permission = Permission::create(['code' => 'inventory.stock.manage', 'name' => 'Manage stock', 'module' => 'inventory']);
        $role->permissions()->attach($permission);
        $counter->roles()->attach($role, ['assigned_at' => now()]);
        $recounter->roles()->attach($role, ['assigned_at' => now()]);

        $branch = Branch::create(['code' => 'RECOUNT-BR', 'name' => 'Recount Branch']);
        $warehouse = Warehouse::create(['branch_id' => $branch->id, 'code' => 'RECOUNT-WH', 'name' => 'Recount Warehouse']);
        $counter->branchAccess()->attach($branch, ['assigned_at' => now()]);
        $recounter->branchAccess()->attach($branch, ['assigned_at' => now()]);

        $category = ProductCategory::create(['code' => 'RECOUNT-CAT', 'name' => 'Recount Category']);
        $unit = Unit::create(['code' => 'RECOUNT-PC', 'name' => 'Pieces', 'unit_type' => 'quantity', 'decimal_places' => 0]);
        $product = Product::create([
            'public_id' => (string) Str::uuid(), 'code' => 'RECOUNT-ITEM', 'name' => 'Recount Item',
            'category_id' => $category->id, 'product_type' => 'stock', 'base_unit_id' => $unit->id,
            'tracking_type' => 'none', 'is_stock_item' => true, 'is_purchasable' => true, 'is_sellable' => true,
        ]);
        $dimension = app(StockDimensionService::class)->getOrCreate($warehouse, (int) $product->id, null, (int) $counter->id);

        $opname = StockOpname::query()->create([
            'opname_no' => 'RECOUNT/'.Str::upper(Str::random(8)), 'branch_id' => $branch->id,
            'warehouse_id' => $warehouse->id, 'count_mode' => 'full', 'status' => 'recount_required',
            'created_by' => $counter->id, 'cutoff_at' => now()->subHour(), 'started_at' => now()->subHour(),
            'completed_at' => now(),
        ]);
        $item = StockOpnameItem::query()->create([
            'stock_opname_id' => $opname->id, 'stock_dimension_id' => $dimension->id,
            'cutoff_on_hand' => '10.000000', 'counted_quantity' => '8.000000',
            'counted_at' => now()->subMinutes(5), 'counted_by' => $counter->id,
            'movement_delta_at_count' => '0.000000', 'expected_at_count' => '10.000000',
            'variance_quantity' => '-2.000000', 'count_status' => 'recount_required',
        ]);

        return [$counter, $recounter, $opname, $item];
    }

    public function test_independent_recount_preserves_initial_count_and_recomputes_final_variance(): void
    {
        [$counter, $recounter, $opname, $item] = $this->fixture();

        $this->actingAs($recounter, 'web')->withHeader('Idempotency-Key', 'independent-recount-0001')
            ->postJson('/api/v1/inventory/stock-opnames/'.$opname->id.'/recounts', [
                'recounts' => [[
                    'stock_opname_item_id' => $item->id,
                    'recount_quantity' => '9.000000',
                    'reason' => 'Independent physical recount completed',
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.stock_opname.status', 'pending_approval')
            ->assertJsonPath('data.stock_opname.items.0.counted_quantity', '8.000000')
            ->assertJsonPath('data.stock_opname.items.0.recount_quantity', '9.000000')
            ->assertJsonPath('data.stock_opname.items.0.variance_quantity', '-1.000000')
            ->assertJsonPath('data.stock_opname.items.0.counted_by', $counter->id)
            ->assertJsonPath('data.stock_opname.items.0.recounted_by', $recounter->id);

        $this->assertDatabaseHas('stock_opname_items', [
            'id' => $item->id, 'counted_quantity' => '8.000000', 'recount_quantity' => '9.000000',
            'variance_quantity' => '-1.000000', 'counted_by' => $counter->id,
            'recounted_by' => $recounter->id, 'count_status' => 'recounted',
            'variance_reason' => 'Independent physical recount completed',
        ]);
    }

    public function test_initial_counter_cannot_submit_independent_recount(): void
    {
        [$counter, , $opname, $item] = $this->fixture();

        $this->actingAs($counter, 'web')
            ->postJson('/api/v1/inventory/stock-opnames/'.$opname->id.'/recounts', [
                'recounts' => [[
                    'stock_opname_item_id' => $item->id,
                    'recount_quantity' => '9.000000',
                    'reason' => 'Attempt by original counter',
                ]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['recounts']);

        $this->assertDatabaseHas('stock_opname_items', [
            'id' => $item->id, 'recount_quantity' => null, 'recounted_by' => null,
        ]);
    }

    public function test_recount_requires_complete_nonzero_variance_scope_and_reason(): void
    {
        [, $recounter, $opname, $item] = $this->fixture();

        $this->actingAs($recounter, 'web')
            ->postJson('/api/v1/inventory/stock-opnames/'.$opname->id.'/recounts', [
                'recounts' => [[
                    'stock_opname_item_id' => $item->id,
                    'recount_quantity' => '9.000000',
                ]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['recounts.0.reason']);
    }
}
