<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Branch;
use App\Models\Permission;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockLedger;
use App\Models\SerialNumber;
use App\Models\WarehouseLocation;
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

    public function test_reconciliation_reports_only_stock_dimension_balance_differences_without_mutating_stock(): void
    {
        $refs = $this->setupInventoryActor();

        $this->actingAs($refs['user'], 'web')->withHeader('Idempotency-Key', 'inventory-reconcile-0001')
            ->postJson('/api/v1/inventory/adjustments', [
                'warehouse_id' => $refs['warehouse']->id,
                'product_id' => $refs['product']->id,
                'direction' => 'in',
                'unit_cost_base' => '1.25000000',
                'source_reference' => 'TEST-COST-EVIDENCE',
                'quantity' => '10.000000',
                'reason' => 'Opening stock for reconciliation',
            ])->assertCreated();

        $this->getJson('/api/v1/inventory/reconciliation')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $balance = StockBalance::query()->firstOrFail();
        $balance->update([
            'on_hand' => '6.000000',
            'reserved_quantity' => '1.000000',
            'qty_in_transit' => '2.000000',
        ]);

        \Illuminate\Support\Facades\DB::table('stock_reservations')->insert([
            'reservation_no' => 'RSV-RECON-001',
            'branch_id' => $refs['branch']->id,
            'warehouse_id' => $refs['warehouse']->id,
            'source_type' => 'sales_order',
            'source_id' => 1,
            'source_line_id' => 1,
            'stock_balance_id' => $balance->id,
            'stock_dimension_id' => $balance->stock_dimension_id,
            'product_id' => $refs['product']->id,
            'variant_id' => null,
            'variant_key' => 0,
            'qty_reserved' => '2.000000',
            'qty_fulfilled' => '0.000000',
            'qty_released' => '0.000000',
            'status' => 'active',
            'created_by' => $refs['user']->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $eventId = (string) \Illuminate\Support\Str::uuid();
        \Illuminate\Support\Facades\DB::table('stock_ledger')->insert([
            'event_id' => $eventId,
            'branch_id' => $refs['branch']->id,
            'stock_dimension_id' => $balance->stock_dimension_id,
            'transaction_uuid' => $eventId,
            'warehouse_id' => $refs['warehouse']->id,
            'product_id' => $refs['product']->id,
            'variant_id' => null,
            'movement_type' => 'transfer_dispatch',
            'quantity_delta' => '-3.000000',
            'qty_in' => '0.000000',
            'qty_out' => '3.000000',
            'source_type' => 'stock_transfer',
            'source_id' => 1,
            'source_line_id' => 1,
            'source_reference' => 'ST-RECON-001',
            'reason' => 'Reconciliation test transfer dispatch',
            'created_by' => $refs['user']->id,
            'occurred_at' => now(),
            'transaction_date' => now(),
            'posted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // A second warehouse in the same branch is not visible merely because
        // the operator can access the first warehouse directly.
        $otherWarehouse = Warehouse::query()->create([
            'branch_id' => $refs['branch']->id,
            'code' => 'OTHER',
            'name' => 'Other Warehouse',
        ]);
        $otherDimension = app(\App\Services\Inventory\StockDimensionService::class)->getOrCreate(
            $otherWarehouse,
            $refs['product']->id,
            null,
            $refs['user']->id,
        );
        StockBalance::query()->create([
            'stock_dimension_id' => $otherDimension->id,
            'warehouse_id' => $otherWarehouse->id,
            'product_id' => $refs['product']->id,
            'variant_id' => null,
            'variant_key' => 0,
            'on_hand' => '5.000000',
        ]);

        $response = $this->getJson('/api/v1/inventory/reconciliation')->assertOk();
        $response->assertJsonCount(1, 'data');
        $item = $response->json('data.0');

        $this->assertSame($balance->stock_dimension_id, (int) $item['stock_dimension_id']);
        $this->assertEquals(6.0, (float) $item['on_hand']);
        $this->assertEquals(7.0, (float) $item['ledger_quantity']);
        $this->assertEquals(-1.0, (float) $item['discrepancy']);
        $this->assertEquals(1.0, (float) $item['reserved_quantity']);
        $this->assertEquals(2.0, (float) $item['reservation_quantity']);
        $this->assertEquals(-1.0, (float) $item['reserved_discrepancy']);
        $this->assertEquals(2.0, (float) $item['qty_in_transit']);
        $this->assertEquals(3.0, (float) $item['transfer_in_transit_quantity']);
        $this->assertEquals(-1.0, (float) $item['in_transit_discrepancy']);
        $this->assertSame(2, StockLedger::query()->count());
        $this->assertDatabaseHas('stock_balances', ['id' => $balance->id, 'on_hand' => '6.000000']);
    }

    public function test_adjustment_in_and_out_update_balance_and_append_ledger(): void
    {
        $refs = $this->setupInventoryActor();
        $location = \App\Models\WarehouseLocation::query()->create([
            'warehouse_id' => $refs['warehouse']->id,
            'code' => 'BIN-A-01',
            'name' => 'Bin A-01',
            'location_type' => 'bin',
            'is_active' => true,
        ]);
        $this->actingAs($refs['user'], 'web')->withHeader('Idempotency-Key', 'inventory-in-0001')
            ->postJson('/api/v1/inventory/adjustments', [
                'warehouse_id' => $refs['warehouse']->id, 'product_id' => $refs['product']->id,
                'location_id' => $location->id,
                'direction' => 'in', 'unit_cost_base' => '1.25000000', 'source_reference' => 'TEST-COST-EVIDENCE', 'quantity' => '10.500000', 'reason' => 'Opening stock',
            ])->assertCreated()->assertJsonPath('data.stock_movement.movement_type', 'adjustment_in');

        $this->withHeader('Idempotency-Key', 'inventory-out-0001')
            ->postJson('/api/v1/inventory/adjustments', [
                'warehouse_id' => $refs['warehouse']->id, 'product_id' => $refs['product']->id,
                'location_id' => $location->id,
                'direction' => 'out', 'quantity' => '3.250000', 'reason' => 'Koreksi stok opname',
            ])->assertCreated();

        $this->assertDatabaseHas('stock_balances', [
            'warehouse_id' => $refs['warehouse']->id,
            'product_id' => $refs['product']->id,
            'on_hand' => '7.250000',
        ]);
        $this->assertDatabaseCount('stock_ledger', 2);
        $this->assertDatabaseHas('stock_ledger', [
            'movement_type' => 'adjustment_out',
            'quantity_delta' => '-3.250000',
            'qty_in' => '0.000000',
            'qty_out' => '3.250000',
            'branch_id' => $refs['branch']->id,
        ]);
        $this->assertDatabaseCount('stock_dimensions', 1);
        $balance = StockBalance::query()->firstOrFail();
        $this->assertNotNull($balance->stock_dimension_id);
        $this->assertSame(64, strlen((string) $balance->dimension->canonical_key));
        $this->assertSame($location->id, (int) $balance->dimension->location_id);
        $this->assertDatabaseHas('stock_ledger', [
            'transaction_uuid' => StockLedger::query()->value('event_id'),
            'stock_dimension_id' => $balance->stock_dimension_id,
        ]);
    }



    public function test_stock_dimensions_are_canonical_and_enforce_batch_or_serial_tracking(): void
    {
        $refs = $this->setupInventoryActor();
        $product = $refs['product'];
        $warehouse = $refs['warehouse'];
        $user = $refs['user'];
        $service = app(\App\Services\Inventory\StockDimensionService::class);

        $product->update(['tracking_type' => 'batch']);
        $location = WarehouseLocation::query()->create([
            'warehouse_id' => $warehouse->id,
            'code' => 'A-01',
            'name' => 'Rack A / Bin 01',
            'location_type' => 'bin',
            'is_active' => true,
        ]);
        $batchA = Batch::query()->create(['product_id' => $product->id, 'batch_no' => 'BATCH-A', 'status' => 'active']);
        $batchB = Batch::query()->create(['product_id' => $product->id, 'batch_no' => 'BATCH-B', 'status' => 'active']);

        try {
            $service->getOrCreate($warehouse, $product->id, null, $user->id);
            $this->fail('Batch-tracked products must include a batch dimension.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('batch_id', $exception->errors());
        }

        $dimensionA = $service->getOrCreate($warehouse, $product->id, null, $user->id, $location->id, $batchA->id);
        $dimensionAAgain = $service->getOrCreate($warehouse, $product->id, null, $user->id, $location->id, $batchA->id);
        $dimensionB = $service->getOrCreate($warehouse, $product->id, null, $user->id, $location->id, $batchB->id);

        $this->assertSame($dimensionA->id, $dimensionAAgain->id);
        $this->assertNotSame($dimensionA->id, $dimensionB->id);
        $this->assertDatabaseCount('stock_dimensions', 2);

        $product->update(['tracking_type' => 'serial']);
        $serial = SerialNumber::query()->create([
            'product_id' => $product->id,
            'serial_no' => 'SERIAL-0001',
        ]);
        try {
            $service->getOrCreate($warehouse, $product->id, null, $user->id);
            $this->fail('Serial-tracked products must include a serial number dimension.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('serial_id', $exception->errors());
        }
        $serialDimension = $service->getOrCreate($warehouse, $product->id, null, $user->id, $location->id, null, $serial->id);
        $this->assertSame($serial->id, $serialDimension->serial_id);
    }

    public function test_stock_ledger_is_immutable_and_available_quantity_excludes_blocked_stock(): void
    {
        $refs = $this->setupInventoryActor();
        $this->actingAs($refs['user'], 'web')->withHeader('Idempotency-Key', 'inventory-immutable-0001')
            ->postJson('/api/v1/inventory/adjustments', [
                'warehouse_id' => $refs['warehouse']->id,
                'product_id' => $refs['product']->id,
                'direction' => 'in',
                'unit_cost_base' => '1.25000000',
                'source_reference' => 'TEST-COST-EVIDENCE',
                'quantity' => '10.000000',
                'reason' => 'Opening stock',
            ])->assertCreated();

        $balance = StockBalance::query()->firstOrFail();
        $balance->update([
            'reserved_quantity' => '1.000000',
            'qty_quarantine' => '2.000000',
            'qty_damaged' => '1.000000',
        ]);
        $this->assertSame('6.000000', $balance->fresh()->available_quantity);

        $ledger = StockLedger::query()->firstOrFail();
        try {
            $ledger->update(['reason' => 'Tampered']);
            $this->fail('Posted stock ledger rows must not be updateable.');
        } catch (\LogicException $exception) {
            $this->assertStringContainsString('immutable', $exception->getMessage());
        }

        try {
            $ledger->delete();
            $this->fail('Posted stock ledger rows must not be deletable.');
        } catch (\LogicException $exception) {
            $this->assertStringContainsString('immutable', $exception->getMessage());
        }

        $this->assertDatabaseHas('stock_ledger', ['id' => $ledger->id, 'reason' => 'Opening stock']);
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
        $this->assertDatabaseCount('stock_balances', 0);
    }

    public function test_inventory_endpoints_enforce_warehouse_scope_and_permissions(): void
    {
        $refs = $this->setupInventoryActor(['inventory.stock.view']);
        $this->actingAs($refs['user'], 'web')->getJson('/api/v1/inventory/balances')->assertOk();
        $this->withHeader('Idempotency-Key', 'inventory-forbidden-0001')->postJson('/api/v1/inventory/adjustments', [
            'warehouse_id' => $refs['warehouse']->id, 'product_id' => $refs['product']->id,
            'direction' => 'in', 'unit_cost_base' => '1.25000000', 'source_reference' => 'TEST-COST-EVIDENCE', 'quantity' => '1.000000', 'reason' => 'Not allowed',
        ])->assertForbidden();

        $other = User::create(['name' => 'Other', 'email' => 'other-inventory@example.test', 'password' => 'StrongPassword!123']);
        $role = Role::create(['code' => 'OTHER_INVENTORY', 'name' => 'Other Inventory']);
        $role->permissions()->attach(Permission::where('code', 'inventory.stock.view')->first());
        $other->roles()->attach($role, ['assigned_at' => now()]);
        $this->app['auth']->forgetGuards();
        $this->actingAs($other, 'web')->getJson('/api/v1/inventory/balances')->assertOk()->assertJsonCount(0, 'data');
    }
}
