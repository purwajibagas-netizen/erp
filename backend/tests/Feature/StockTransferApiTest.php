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
use Tests\TestCase;

class StockTransferApiTest extends TestCase
{
    use RefreshDatabase;

    private function createStockBalance(Warehouse $warehouse, Product $product, int $actorId, string $onHand, string $reserved = '0.000000'): StockBalance
    {
        $dimension = app(\\App\\Services\\Inventory\\StockDimensionService::class)->getOrCreate(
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
        ]);
    }


    private function setupActor(): array
    {
        $user = User::create(['name' => 'Transfer Operator', 'email' => 'transfer@example.test', 'password' => 'StrongPassword!123']);
        $role = Role::create(['code' => 'TRANSFER_OPERATOR', 'name' => 'Transfer Operator']);
        foreach (['inventory.stock.view', 'inventory.transfers.view', 'inventory.transfers.manage'] as $code) {
            $permission = Permission::create(['code' => $code, 'name' => $code, 'module' => 'inventory']);
            $role->permissions()->attach($permission);
        }
        $user->roles()->attach($role, ['assigned_at' => now()]);
        $branchA = Branch::create(['code' => 'TR-A', 'name' => 'Branch A']);
        $branchB = Branch::create(['code' => 'TR-B', 'name' => 'Branch B']);
        $source = Warehouse::create(['branch_id' => $branchA->id, 'code' => 'WH-A', 'name' => 'Warehouse A']);
        $destination = Warehouse::create(['branch_id' => $branchB->id, 'code' => 'WH-B', 'name' => 'Warehouse B']);
        $category = ProductCategory::create(['code' => 'TR-GEN', 'name' => 'Transfer General']);
        $unit = Unit::create(['code' => 'TR-PC', 'name' => 'Pieces', 'unit_type' => 'quantity', 'decimal_places' => 0]);
        $product = Product::create([
            'public_id' => (string) \Illuminate\Support\Str::uuid(), 'code' => 'TR-ITEM', 'name' => 'Transfer Item',
            'category_id' => $category->id, 'product_type' => 'stock', 'base_unit_id' => $unit->id,
            'tracking_type' => 'none', 'is_stock_item' => true, 'is_purchasable' => true, 'is_sellable' => true,
        ]);
        $user->warehouseAccess()->attach([$source->id, $destination->id]);
        return compact('user', 'source', 'destination', 'product');
    }

    public function test_dispatch_moves_stock_to_in_transit_and_receipt_adds_destination_stock(): void
    {
        $refs = $this->setupActor();
        $this->createStockBalance($refs['source'], $refs['product'], $refs['user']->id, '12.000000', '2.000000');
        $this->actingAs($refs['user'], 'web')->withHeader('Idempotency-Key', 'transfer-create-0001')
            ->postJson('/api/v1/inventory/transfers', [
                'source_warehouse_id' => $refs['source']->id, 'destination_warehouse_id' => $refs['destination']->id,
                'items' => [['product_id' => $refs['product']->id, 'quantity' => '5.000000']],
            ])->assertCreated()->assertJsonPath('data.stock_transfer.status', 'draft');
        $transferId = (int) \App\Models\StockTransfer::query()->value('id');
        $lineId = (int) \App\Models\StockTransferLine::query()->where('stock_transfer_id', $transferId)->value('id');

        $this->withHeader('Idempotency-Key', 'transfer-dispatch-0001')
            ->postJson("/api/v1/inventory/transfers/{$transferId}/dispatch")
            ->assertOk()->assertJsonPath('data.stock_transfer.status', 'in_transit');

        $this->assertDatabaseHas('stock_balances', ['warehouse_id' => $refs['source']->id, 'product_id' => $refs['product']->id, 'on_hand' => '7.000000', 'qty_in_transit' => '5.000000', 'reserved_quantity' => '2.000000']);
        $this->assertDatabaseMissing('stock_balances', ['warehouse_id' => $refs['destination']->id, 'product_id' => $refs['product']->id]);
        $this->assertDatabaseHas('stock_ledger', ['movement_type' => 'transfer_dispatch', 'quantity_delta' => '-5.000000']);
        $this->assertDatabaseCount('outbox_messages', 1);
        $this->assertDatabaseHas('stock_transfer_legs', ['stock_transfer_id' => $transferId, 'leg_type' => 'DISPATCH', 'warehouse_id' => $refs['source']->id, 'transfer_line_id' => $lineId, 'quantity' => '5.000000']);

        $this->withHeader('Idempotency-Key', 'transfer-receive-0001')
            ->postJson("/api/v1/inventory/transfers/{$transferId}/receive")
            ->assertOk()->assertJsonPath('data.stock_transfer.status', 'received');
        $this->assertDatabaseHas('stock_balances', ['warehouse_id' => $refs['destination']->id, 'product_id' => $refs['product']->id, 'on_hand' => '5.000000']);
        $this->assertDatabaseHas('stock_balances', ['warehouse_id' => $refs['source']->id, 'product_id' => $refs['product']->id, 'qty_in_transit' => '0.000000']);
        $this->assertDatabaseHas('stock_ledger', ['movement_type' => 'transfer_receipt', 'quantity_delta' => '5.000000']);
        $this->assertDatabaseCount('stock_ledger', 2);
        $this->assertDatabaseCount('outbox_messages', 2);
        $this->assertDatabaseHas('stock_transfer_legs', ['stock_transfer_id' => $transferId, 'leg_type' => 'RECEIPT', 'warehouse_id' => $refs['destination']->id, 'transfer_line_id' => $lineId, 'quantity' => '5.000000']);
        $this->assertDatabaseHas('stock_transfer_legs', ['stock_transfer_id' => $transferId, 'leg_type' => 'RECEIPT', 'stock_ledger_id' => \App\Models\StockLedger::query()->where('movement_type', 'transfer_receipt')->value('id')]);
        $this->assertDatabaseCount('stock_transfer_legs', 2);
    }

    public function test_dispatch_rejects_quantity_that_would_consume_reserved_stock(): void
    {
        $refs = $this->setupActor();
        $this->createStockBalance($refs['source'], $refs['product'], $refs['user']->id, '5.000000', '3.000000');
        $this->actingAs($refs['user'], 'web')->withHeader('Idempotency-Key', 'transfer-create-0002')
            ->postJson('/api/v1/inventory/transfers', [
                'source_warehouse_id' => $refs['source']->id, 'destination_warehouse_id' => $refs['destination']->id,
                'items' => [['product_id' => $refs['product']->id, 'quantity' => '3.000000']],
            ])->assertCreated();
        $transferId = (int) \App\Models\StockTransfer::query()->value('id');

        $this->withHeader('Idempotency-Key', 'transfer-dispatch-0002')
            ->postJson("/api/v1/inventory/transfers/{$transferId}/dispatch")
            ->assertUnprocessable();

        $this->assertDatabaseHas('stock_transfers', ['id' => $transferId, 'status' => 'draft']);
        $this->assertDatabaseHas('stock_balances', ['warehouse_id' => $refs['source']->id, 'product_id' => $refs['product']->id, 'on_hand' => '5.000000']);
        $this->assertDatabaseCount('stock_ledger', 0);
        $this->assertDatabaseCount('outbox_messages', 0);
    }
}
