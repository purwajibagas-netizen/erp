<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Branch;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\SerialNumber;
use App\Models\StockBalance;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class StockReservationApiTest extends TestCase
{
    use RefreshDatabase;

    private function createStockBalance(Warehouse $warehouse, Product $product, int $actorId, string $onHand, string $reserved = '0.000000', ?int $batchId = null): StockBalance
    {
        $dimension = app(\App\Services\Inventory\StockDimensionService::class)->getOrCreate(
            $warehouse,
            (int) $product->id,
            null,
            $actorId,
            batchId: $batchId,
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


    private function setupReferences(): array
    {
        $branch = Branch::create(['code' => 'RSV', 'name' => 'Reservation Branch']);
        $warehouse = Warehouse::create(['branch_id' => $branch->id, 'code' => 'RSV-MAIN', 'name' => 'Reservation Warehouse']);
        $currency = Currency::create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 0]);
        $unit = Unit::create(['code' => 'PCS', 'name' => 'Pieces', 'unit_type' => 'quantity', 'decimal_places' => 0]);
        $category = ProductCategory::create(['code' => 'RSV-CAT', 'name' => 'Reservation Category']);
        $product = Product::create([
            'public_id' => (string) Str::uuid(), 'code' => 'RSV-ITEM', 'name' => 'Reservation Item',
            'category_id' => $category->id, 'product_type' => 'stock', 'base_unit_id' => $unit->id,
            'tracking_type' => 'none', 'is_stock_item' => true, 'is_purchasable' => true, 'is_sellable' => true,
        ]);
        $group = CustomerGroup::create(['code' => 'RSV-CUST', 'name' => 'Reservation Customer Group']);
        $customer = Customer::create(['code' => 'RSV-CUSTOMER', 'name' => 'Reservation Customer', 'customer_group_id' => $group->id]);
        $user = User::create(['name' => 'Reservation Operator', 'email' => 'reservation@example.test', 'password' => 'StrongPassword!123']);
        $role = Role::create(['code' => 'RSV-OPERATOR', 'name' => 'Reservation Operator']);
        foreach (['sales.orders.manage', 'inventory.stock.reserve', 'inventory.stock.view'] as $code) {
            $permission = Permission::create(['code' => $code, 'name' => $code, 'module' => 'inventory']);
            $role->permissions()->attach($permission);
        }
        $user->roles()->attach($role, ['assigned_at' => now()]);
        $user->branchAccess()->attach($branch);
        $user->warehouseAccess()->attach($warehouse);

        return compact('branch', 'warehouse', 'currency', 'unit', 'product', 'customer', 'user');
    }

    private function createSalesOrder(array $refs, string $quantity = '8.000000'): int
    {
        $response = $this->withHeader('Idempotency-Key', 'reservation-so-create-0001')
            ->postJson('/api/v1/sales/orders', [
                'branch_id' => $refs['branch']->id,
                'customer_id' => $refs['customer']->id,
                'order_date' => '2026-12-12',
                'currency_id' => $refs['currency']->id,
                'items' => [[
                    'product_id' => $refs['product']->id,
                    'qty_ordered' => $quantity,
                    'unit_id' => $refs['unit']->id,
                    'unit_price' => '10.0000',
                ]],
            ])->assertCreated();

        return (int) $response->json('data.sales_order.id');
    }


    public function test_batch_tracked_reservation_uses_explicit_dimension_and_excludes_quarantine_and_damaged_stock(): void
    {
        $refs = $this->setupReferences();
        $refs['product']->update(['tracking_type' => 'batch']);
        $batch = Batch::query()->create(['product_id' => $refs['product']->id, 'batch_no' => 'RSV-BATCH-01']);
        $this->actingAs($refs['user'], 'web');
        $orderId = $this->createSalesOrder($refs);
        $lineId = (int) \App\Models\SalesOrderItem::query()->where('sales_order_id', $orderId)->value('id');
        $balance = $this->createStockBalance($refs['warehouse'], $refs['product'], $refs['user']->id, '10.000000', '0.000000', $batch->id);
        $balance->update(['qty_quarantine' => '2.000000', 'qty_damaged' => '1.000000']);

        $this->withHeader('Idempotency-Key', 'reservation-batch-over-available')
            ->postJson("/api/v1/sales/orders/{$orderId}/reserve", [
                'sales_order_item_id' => $lineId,
                'warehouse_id' => $refs['warehouse']->id,
                'quantity' => '8.000000',
                'batch_id' => $batch->id,
            ])->assertUnprocessable();

        $response = $this->withHeader('Idempotency-Key', 'reservation-batch-valid-0001')
            ->postJson("/api/v1/sales/orders/{$orderId}/reserve", [
                'sales_order_item_id' => $lineId,
                'warehouse_id' => $refs['warehouse']->id,
                'quantity' => '7.000000',
                'batch_id' => $batch->id,
            ])->assertCreated();

        $dimensionId = (int) $response->json('data.reservation.stock_dimension_id');
        $this->assertSame($balance->stock_dimension_id, $dimensionId);
        $this->assertDatabaseHas('stock_reservations', [
            'source_line_id' => $lineId,
            'stock_dimension_id' => $dimensionId,
            'qty_reserved' => '7.000000',
        ]);
        $this->assertSame('7.000000', (string) $balance->fresh()->reserved_quantity);
        $this->assertSame('0.000000', (string) $balance->fresh()->available_quantity);
    }

    public function test_reservation_reduces_available_not_physical_on_hand_and_release_restores_availability(): void
    {
        $refs = $this->setupReferences();
        $this->actingAs($refs['user'], 'web');
        $orderId = $this->createSalesOrder($refs);
        $lineId = (int) \App\Models\SalesOrderItem::query()->where('sales_order_id', $orderId)->value('id');
        $balance = $this->createStockBalance($refs['warehouse'], $refs['product'], $refs['user']->id, '10.000000');

        $reserved = $this->withHeader('Idempotency-Key', 'reservation-create-0001')->postJson("/api/v1/sales/orders/{$orderId}/reserve", [
            'sales_order_item_id' => $lineId,
            'warehouse_id' => $refs['warehouse']->id, 'quantity' => '4.000000',
        ])->assertCreated()->assertJsonPath('data.reservation.status', 'active');

        $this->assertDatabaseHas('stock_balances', ['id' => $balance->id, 'on_hand' => '10.000000', 'reserved_quantity' => '4.000000']);
        $this->assertDatabaseCount('stock_ledger', 0);
        $this->assertSame('6.000000', $balance->fresh()->available_quantity);

        $reservationId = (int) $reserved->json('data.reservation.id');
        $this->withHeader('Idempotency-Key', 'reservation-release-0001')
            ->postJson("/api/v1/inventory/reservations/{$reservationId}/release", ['quantity' => '1.500000'])
            ->assertOk()
            ->assertJsonPath('data.reservation.status', 'active');

        $this->assertDatabaseHas('stock_balances', ['id' => $balance->id, 'on_hand' => '10.000000', 'reserved_quantity' => '2.500000']);
        $this->assertDatabaseCount('stock_ledger', 0);
        $this->assertSame('7.500000', $balance->fresh()->available_quantity);
    }

    public function test_reservation_rejects_quantity_above_available_stock_without_backorder(): void
    {
        $refs = $this->setupReferences();
        $this->actingAs($refs['user'], 'web');
        $orderId = $this->createSalesOrder($refs);
        $lineId = (int) \App\Models\SalesOrderItem::query()->where('sales_order_id', $orderId)->value('id');
        $this->createStockBalance($refs['warehouse'], $refs['product'], $refs['user']->id, '3.000000');

        $this->withHeader('Idempotency-Key', 'reservation-insufficient-0001')
            ->postJson('/api/v1/inventory/reservations', [
                'sales_order_id' => $orderId, 'sales_order_item_id' => $lineId,
                'warehouse_id' => $refs['warehouse']->id, 'quantity' => '4.000000',
            ])->assertUnprocessable();

        $this->assertDatabaseCount('stock_reservations', 0);
        $this->assertDatabaseHas('stock_balances', ['warehouse_id' => $refs['warehouse']->id, 'product_id' => $refs['product']->id, 'on_hand' => '3.000000', 'reserved_quantity' => '0.000000']);
        $this->assertDatabaseCount('stock_ledger', 0);
    }

    public function test_reservation_rejects_sales_order_line_from_another_order(): void
    {
        $refs = $this->setupReferences();
        $this->actingAs($refs['user'], 'web');
        $firstOrder = $this->createSalesOrder($refs);
        $firstLine = (int) \App\Models\SalesOrderItem::query()->where('sales_order_id', $firstOrder)->value('id');
        $secondOrder = \App\Models\SalesOrder::query()->create([
            'document_no' => 'SO-OTHER-001', 'branch_id' => $refs['branch']->id,
            'customer_id' => $refs['customer']->id, 'order_date' => '2026-12-12',
            'currency_id' => $refs['currency']->id, 'exchange_rate' => 1, 'status' => 'draft',
            'subtotal' => 10, 'tax_total' => 0, 'grand_total' => 10, 'created_by' => $refs['user']->id,
        ]);
        $this->createStockBalance($refs['warehouse'], $refs['product'], $refs['user']->id, '10.000000');

        $this->withHeader('Idempotency-Key', 'reservation-wrong-line-0001')
            ->postJson('/api/v1/inventory/reservations', [
                'sales_order_id' => $secondOrder->id, 'sales_order_item_id' => $firstLine,
                'warehouse_id' => $refs['warehouse']->id, 'quantity' => '1.000000',
            ])->assertNotFound();

        $this->assertDatabaseCount('stock_reservations', 0);
    }

    public function test_reservation_index_is_permission_gated_scoped_and_filterable(): void
    {
        $refs = $this->setupReferences();
        $this->actingAs($refs['user'], 'web');
        $orderId = $this->createSalesOrder($refs);
        $lineId = (int) \App\Models\SalesOrderItem::query()->where('sales_order_id', $orderId)->value('id');
        $balance = $this->createStockBalance($refs['warehouse'], $refs['product'], $refs['user']->id, '10.000000');

        $this->withHeader('Idempotency-Key', 'reservation-index-create-001')->postJson('/api/v1/inventory/reservations', [
            'sales_order_id' => $orderId, 'sales_order_item_id' => $lineId,
            'warehouse_id' => $refs['warehouse']->id, 'quantity' => '2.000000',
        ])->assertCreated();

        $foreignBranch = Branch::create(['code' => 'RSV-OTHER', 'name' => 'Other Branch']);
        $foreignWarehouse = Warehouse::create(['branch_id' => $foreignBranch->id, 'code' => 'RSV-OTHER-WH', 'name' => 'Other Warehouse']);
        $foreignBalance = $this->createStockBalance($foreignWarehouse, $refs['product'], $refs['user']->id, '10.000000', '1.000000');
        \App\Models\StockReservation::query()->create([
            'reservation_no' => 'RSV-FOREIGN-001', 'branch_id' => $foreignBranch->id,
            'warehouse_id' => $foreignWarehouse->id, 'source_type' => 'sales_order',
            'source_id' => $orderId, 'source_line_id' => $lineId, 'stock_balance_id' => $foreignBalance->id,
            'stock_dimension_id' => $foreignBalance->stock_dimension_id, 'product_id' => $refs['product']->id, 'variant_key' => 0, 'qty_reserved' => '1.000000',
            'qty_fulfilled' => '0.000000', 'qty_released' => '0.000000',
            'status' => 'active', 'created_by' => $refs['user']->id,
        ]);

        $this->getJson('/api/v1/inventory/reservations?sales_order_id=' . $orderId . '&warehouse_id=' . $refs['warehouse']->id . '&status=active')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.warehouse_id', $refs['warehouse']->id)
            ->assertJsonPath('data.0.qty_reserved', '2.000000')
            ->assertJsonPath('meta.pagination.total', 1);

        $unauthorized = User::create([
            'name' => 'No Inventory View', 'email' => 'no-inventory-view@example.test',
            'password' => 'StrongPassword!123',
        ]);
        $this->actingAs($unauthorized, 'sanctum')
            ->getJson('/api/v1/inventory/reservations')
            ->assertForbidden();
    }


    public function test_serial_tracked_stock_requires_one_available_serial_per_reservation(): void
    {
        $refs = $this->setupReferences();
        $refs['product']->update(['tracking_type' => 'serial']);
        $this->actingAs($refs['user'], 'web');
        $orderId = $this->createSalesOrder($refs, '2.000000');
        $lineId = (int) \App\Models\SalesOrderItem::query()->where('sales_order_id', $orderId)->value('id');
        $serial = SerialNumber::query()->create([
            'product_id' => $refs['product']->id,
            'serial_no' => 'RSV-SERIAL-001',
        ]);
        $dimension = app(\App\Services\Inventory\StockDimensionService::class)->getOrCreate(
            $refs['warehouse'],
            (int) $refs['product']->id,
            null,
            (int) $refs['user']->id,
            serialId: (int) $serial->id,
        );
        $serial->update(['current_stock_dimension_id' => $dimension->id]);
        $balance = StockBalance::query()->create([
            'stock_dimension_id' => $dimension->id,
            'warehouse_id' => $refs['warehouse']->id,
            'product_id' => $refs['product']->id,
            'variant_id' => null,
            'variant_key' => 0,
            'on_hand' => '1.000000',
        ]);

        $this->withHeader('Idempotency-Key', 'reservation-serial-0001')
            ->postJson("/api/v1/sales/orders/{$orderId}/reserve", [
                'sales_order_item_id' => $lineId,
                'warehouse_id' => $refs['warehouse']->id,
                'quantity' => '1.000000',
                'serial_id' => $serial->id,
            ])->assertCreated()->assertJsonPath('data.reservation.status', 'active');

        $this->assertDatabaseHas('stock_balances', [
            'id' => $balance->id,
            'on_hand' => '1.000000',
            'reserved_quantity' => '1.000000',
        ]);
        $this->assertDatabaseHas('stock_reservations', [
            'stock_dimension_id' => $dimension->id,
            'qty_reserved' => '1.000000',
            'status' => 'active',
        ]);
        $this->getJson('/api/v1/inventory/serial-numbers?product_id='.$refs['product']->id.'&available_for_reservation=1')
            ->assertOk()->assertJsonCount(0, 'data');

        $this->withHeader('Idempotency-Key', 'reservation-serial-0002')
            ->postJson("/api/v1/sales/orders/{$orderId}/reserve", [
                'sales_order_item_id' => $lineId,
                'warehouse_id' => $refs['warehouse']->id,
                'quantity' => '1.000000',
                'serial_id' => $serial->id,
            ])->assertUnprocessable();

        $this->assertDatabaseCount('stock_reservations', 1);
        $this->assertDatabaseHas('stock_balances', [
            'id' => $balance->id,
            'reserved_quantity' => '1.000000',
        ]);
    }

}
