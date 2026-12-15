<?php

namespace Tests\\Feature;

use App\\Models\\Branch;
use App\\Models\\Permission;
use App\\Models\\Product;
use App\\Models\\ProductCategory;
use App\\Models\\Role;
use App\\Models\\StockBalance;
use App\\Models\\StockOpname;
use App\\Models\\StockOpnameItem;
use App\\Models\\Unit;
use App\\Models\\User;
use App\\Models\\Warehouse;
use App\\Services\\Inventory\\StockDimensionService;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Support\\Str;
use Tests\\TestCase;

class StockOpnameCountSubmissionApiTest extends TestCase
{
    use RefreshDatabase;

    private function makeCountingOpname(string $onHand = '10.000000'): array
    {
        $user = User::create(['name' => 'Blind Counter', 'email' => 'blind-counter@example.test', 'password' => 'StrongPassword!123']);
        $role = Role::create(['code' => 'BLIND_COUNTER', 'name' => 'Blind Counter']);
        $permission = Permission::create(['code' => 'inventory.stock.manage', 'name' => 'Manage stock', 'module' => 'inventory']);
        $role->permissions()->attach($permission);
        $user->roles()->attach($role, ['assigned_at' => now()]);

        $branch = Branch::create(['code' => 'BLIND-BR', 'name' => 'Blind Count Branch']);
        $warehouse = Warehouse::create(['branch_id' => $branch->id, 'code' => 'BLIND-WH', 'name' => 'Blind Count Warehouse']);
        $user->branchAccess()->attach($branch, ['assigned_at' => now()]);

        $category = ProductCategory::create(['code' => 'BLIND-CAT', 'name' => 'Blind Count Category']);
        $unit = Unit::create(['code' => 'BLIND-PC', 'name' => 'Pieces', 'unit_type' => 'quantity', 'decimal_places' => 0]);
        $product = Product::create([
            'public_id' => (string) Str::uuid(), 'code' => 'BLIND-ITEM', 'name' => 'Blind Count Item',
            'category_id' => $category->id, 'product_type' => 'stock', 'base_unit_id' => $unit->id,
            'tracking_type' => 'none', 'is_stock_item' => true, 'is_purchasable' => true, 'is_sellable' => true,
        ]);

        $dimension = app(StockDimensionService::class)->getOrCreate($warehouse, (int) $product->id, null, (int) $user->id);
        StockBalance::query()->create([
            'stock_dimension_id' => $dimension->id, 'warehouse_id' => $warehouse->id,
            'product_id' => $product->id, 'variant_id' => null, 'variant_key' => 0, 'on_hand' => $onHand,
        ]);

        $opname = StockOpname::query()->create([
            'opname_no' => 'BLIND/2026/0001', 'branch_id' => $branch->id, 'warehouse_id' => $warehouse->id,
            'count_mode' => 'full', 'status' => 'counting', 'created_by' => $user->id,
            'cutoff_at' => now()->subMinutes(10), 'started_at' => now()->subMinutes(10),
        ]);
        $item = StockOpnameItem::query()->create([
            'stock_opname_id' => $opname->id, 'stock_dimension_id' => $dimension->id,
            'cutoff_on_hand' => $onHand, 'count_status' => 'pending',
        ]);

        return [$user, $warehouse, $opname, $item, $dimension];
    }

    public function test_blind_count_hides_cutoff_and_reconciliation_fields_until_submission(): void
    {
        [$user, , $opname, $item] = $this->makeCountingOpname();

        $this->actingAs($user, 'web')
            ->getJson('/api/v1/inventory/stock-opnames/'.$opname->id)
            ->assertOk()
            ->assertJsonMissingPath('data.items.0.cutoff_on_hand')
            ->assertJsonMissingPath('data.items.0.expected_at_count')
            ->assertJsonMissingPath('data.items.0.variance_quantity')
            ->assertJsonPath('data.items.0.id', $item->id);
    }

    public function test_count_submission_reconciles_posted_ledger_movements_and_routes_nonzero_variance_to_recount(): void
    {
        [$user, $warehouse, $opname, $item, $dimension] = $this->makeCountingOpname('10.000000');
        $movementAt = now()->subMinutes(5);
        $eventId = (string) Str::uuid();
        \\Illuminate\\Support\\Facades\\DB::table('stock_ledger')->insert([
            'event_id' => $eventId, 'transaction_uuid' => $eventId, 'branch_id' => $opname->branch_id,
            'stock_dimension_id' => $dimension->id, 'warehouse_id' => $warehouse->id,
            'product_id' => $dimension->product_id, 'variant_id' => null, 'movement_type' => 'goods_receipt',
            'quantity_delta' => '3.000000', 'qty_in' => '3.000000', 'qty_out' => '0.000000',
            'source_type' => 'goods_receipt', 'source_id' => 1, 'source_line_id' => 1,
            'source_reference' => 'GR-TEST', 'reason' => 'Test receipt', 'created_by' => $user->id,
            'occurred_at' => $movementAt, 'transaction_date' => $movementAt, 'posted_at' => $movementAt,
            'created_at' => $movementAt, 'updated_at' => $movementAt,
        ]);

        $this->actingAs($user, 'web')->withHeader('Idempotency-Key', 'blind-count-submit-0001')
            ->postJson('/api/v1/inventory/stock-opnames/'.$opname->id.'/counts', [
                'counts' => [['stock_opname_item_id' => $item->id, 'counted_quantity' => '12.000000']],
            ])
            ->assertOk()
            ->assertJsonPath('data.stock_opname.status', 'recount_required')
            ->assertJsonPath('data.stock_opname.items.0.expected_at_count', '13.000000')
            ->assertJsonPath('data.stock_opname.items.0.variance_quantity', '-1.000000');

        $this->assertDatabaseHas('stock_opname_items', [
            'id' => $item->id, 'movement_delta_at_count' => '3.000000',
            'expected_at_count' => '13.000000', 'variance_quantity' => '-1.000000',
            'counted_by' => $user->id, 'count_status' => 'recount_required',
        ]);
        $this->assertDatabaseHas('stock_opnames', ['id' => $opname->id, 'status' => 'recount_required']);
    }

    public function test_zero_variance_submission_moves_to_pending_approval_and_cannot_be_overwritten(): void
    {
        [$user, , $opname, $item] = $this->makeCountingOpname('10.000000');

        $this->actingAs($user, 'web')->withHeader('Idempotency-Key', 'blind-count-submit-0002')
            ->postJson('/api/v1/inventory/stock-opnames/'.$opname->id.'/counts', [
                'counts' => [['stock_opname_item_id' => $item->id, 'counted_quantity' => '10.000000']],
            ])
            ->assertOk()
            ->assertJsonPath('data.stock_opname.status', 'pending_approval');

        $this->withHeader('Idempotency-Key', 'blind-count-submit-0003')
            ->postJson('/api/v1/inventory/stock-opnames/'.$opname->id.'/counts', [
                'counts' => [['stock_opname_item_id' => $item->id, 'counted_quantity' => '9.000000']],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
    }

    public function test_submission_rejects_partial_or_foreign_item_scope(): void
    {
        [$user, , $opname] = $this->makeCountingOpname();

        $this->actingAs($user, 'web')
            ->postJson('/api/v1/inventory/stock-opnames/'.$opname->id.'/counts', [
                'counts' => [['stock_opname_item_id' => 999999, 'counted_quantity' => '1']],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['counts']);
    }
}
