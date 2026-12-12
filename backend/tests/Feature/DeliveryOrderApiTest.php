<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Branch;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\OutboxMessage;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\SerialNumber;
use App\Models\SalesOrderItem;
use App\Models\StockBalance;
use App\Models\StockReservation;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class DeliveryOrderApiTest extends TestCase
{
    use RefreshDatabase;

    private function createStockBalance(Warehouse $warehouse, Product $product, int $actorId, string $onHand, string $reserved = '0.000000'): StockBalance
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
        ]);
    }


    private function setupReferences(): array
    {
        $branch = Branch::create(['code' => 'DO-BR', 'name' => 'Delivery Branch']);
        $warehouse = Warehouse::create(['branch_id' => $branch->id, 'code' => 'DO-WH', 'name' => 'Delivery Warehouse']);
        $currency = Currency::create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 0]);
        $unit = Unit::create(['code' => 'DO-PCS', 'name' => 'Pieces', 'unit_type' => 'quantity', 'decimal_places' => 0]);
        $category = ProductCategory::create(['code' => 'DO-CAT', 'name' => 'Delivery Category']);
        $product = Product::create([
            'public_id' => (string) Str::uuid(), 'code' => 'DO-ITEM', 'name' => 'Delivery Item',
            'category_id' => $category->id, 'product_type' => 'stock', 'base_unit_id' => $unit->id,
            'tracking_type' => 'none', 'is_stock_item' => true, 'is_purchasable' => true, 'is_sellable' => true,
        ]);
        $group = CustomerGroup::create(['code' => 'DO-CUST', 'name' => 'Delivery Customer Group']);
        $customer = Customer::create(['code' => 'DO-CUSTOMER', 'name' => 'Delivery Customer', 'customer_group_id' => $group->id]);
        $user = User::create(['name' => 'Delivery Operator', 'email' => 'delivery-operator@example.test', 'password' => 'StrongPassword!123']);
        $role = Role::create(['code' => 'DO-OPERATOR', 'name' => 'Delivery Operator']);
        foreach (['sales.orders.manage', 'inventory.stock.reserve', 'sales.delivery-orders.view', 'sales.delivery-orders.manage'] as $code) {
            $permission = Permission::create(['code' => $code, 'name' => $code, 'module' => 'sales']);
            $role->permissions()->attach($permission);
        }
        $user->roles()->attach($role, ['assigned_at' => now()]);
        $user->branchAccess()->attach($branch);
        $user->warehouseAccess()->attach($warehouse);

        return compact('branch', 'warehouse', 'currency', 'unit', 'product', 'customer', 'user');
    }

    private function createReservedSalesOrder(array $refs): array
    {
        $created = $this->withHeader('Idempotency-Key', 'do-sales-order-create-001')
            ->postJson('/api/v1/sales/orders', [
                'branch_id' => $refs['branch']->id,
                'customer_id' => $refs['customer']->id,
                'order_date' => '2026-12-12',
                'currency_id' => $refs['currency']->id,
                'items' => [[
                    'product_id' => $refs['product']->id,
                    'qty_ordered' => '5.000000',
                    'unit_id' => $refs['unit']->id,
                    'unit_price' => '100.0000',
                ]],
            ])->assertCreated();

        $orderId = (int) $created->json('data.sales_order.id');
        $lineId = (int) SalesOrderItem::query()->where('sales_order_id', $orderId)->value('id');
        $this->createStockBalance($refs['warehouse'], $refs['product'], $refs['user']->id, '8.000000');

        $reservation = $this->withHeader('Idempotency-Key', 'do-reserve-stock-001')
            ->postJson("/api/v1/sales/orders/{$orderId}/reserve", [
                'sales_order_item_id' => $lineId,
                'warehouse_id' => $refs['warehouse']->id,
                'quantity' => '5.000000',
            ])->assertCreated();

        return [$orderId, $lineId, (int) $reservation->json('data.reservation.id')];
    }



    public function test_batch_reservation_is_fulfilled_by_delivery_using_the_selected_dimension(): void
    {
        $refs = $this->setupReferences();
        $refs['product']->update(['tracking_type' => 'batch']);
        $batch = Batch::query()->create(['product_id' => $refs['product']->id, 'batch_no' => 'DO-BATCH-001']);
        $this->actingAs($refs['user'], 'web');
        $orderResponse = $this->withHeader('Idempotency-Key', 'do-batch-order-001')
            ->postJson('/api/v1/sales/orders', [
                'branch_id' => $refs['branch']->id,
                'customer_id' => $refs['customer']->id,
                'order_date' => '2026-12-12',
                'currency_id' => $refs['currency']->id,
                'items' => [[
                    'product_id' => $refs['product']->id,
                    'qty_ordered' => '2.000000',
                    'unit_id' => $refs['unit']->id,
                    'unit_price' => '100.0000',
                ]],
            ])->assertCreated();
        $orderId = (int) $orderResponse->json('data.sales_order.id');
        $lineId = (int) SalesOrderItem::query()->where('sales_order_id', $orderId)->value('id');
        $balance = $this->createStockBalance($refs['warehouse'], $refs['product'], $refs['user']->id, '2.000000', '0.000000');
        $dimension = \App\Models\StockDimension::query()->where('id', $balance->stock_dimension_id)->firstOrFail();
        $dimension = app(\App\Services\Inventory\StockDimensionService::class)->getOrCreate(
            $refs['warehouse'],
            (int) $refs['product']->id,
            null,
            (int) $refs['user']->id,
            batchId: (int) $batch->id,
        );
        $balance->delete();
        $balance = StockBalance::query()->create([
            'stock_dimension_id' => $dimension->id,
            'warehouse_id' => $refs['warehouse']->id,
            'product_id' => $refs['product']->id,
            'variant_id' => null,
            'variant_key' => 0,
            'on_hand' => '2.000000',
        ]);

        $reservation = $this->withHeader('Idempotency-Key', 'do-batch-reserve-001')
            ->postJson("/api/v1/sales/orders/{$orderId}/reserve", [
                'sales_order_item_id' => $lineId,
                'warehouse_id' => $refs['warehouse']->id,
                'quantity' => '2.000000',
                'batch_id' => $batch->id,
            ])->assertCreated();
        $reservationId = (int) $reservation->json('data.reservation.id');

        $delivery = $this->withHeader('Idempotency-Key', 'do-batch-create-001')
            ->postJson('/api/v1/sales/delivery-orders', [
                'sales_order_id' => $orderId,
                'warehouse_id' => $refs['warehouse']->id,
                'delivery_date' => '2026-12-12',
                'items' => [[
                    'sales_order_item_id' => $lineId,
                    'stock_reservation_id' => $reservationId,
                    'qty' => '2.000000',
                ]],
            ])->assertCreated();
        $deliveryId = (int) $delivery->json('data.delivery_order.id');

        $this->withHeader('Idempotency-Key', 'do-batch-post-001')
            ->postJson("/api/v1/sales/delivery-orders/{$deliveryId}/post")
            ->assertOk();

        $this->assertDatabaseHas('stock_balances', [
            'id' => $balance->id,
            'on_hand' => '0.000000',
            'reserved_quantity' => '0.000000',
        ]);
        $this->assertDatabaseHas('stock_ledger', [
            'stock_dimension_id' => $dimension->id,
            'movement_type' => 'delivery_out',
            'qty_out' => '2.000000',
        ]);
    }

    public function test_serial_reservation_is_fulfilled_by_delivery_and_clears_current_dimension(): void
    {
        $refs = $this->setupReferences();
        $refs['product']->update(['tracking_type' => 'serial']);
        $this->actingAs($refs['user'], 'web');
        $orderResponse = $this->withHeader('Idempotency-Key', 'do-serial-order-001')
            ->postJson('/api/v1/sales/orders', [
                'branch_id' => $refs['branch']->id,
                'customer_id' => $refs['customer']->id,
                'order_date' => '2026-12-12',
                'currency_id' => $refs['currency']->id,
                'items' => [[
                    'product_id' => $refs['product']->id,
                    'qty_ordered' => '1.000000',
                    'unit_id' => $refs['unit']->id,
                    'unit_price' => '100.0000',
                ]],
            ])->assertCreated();
        $orderId = (int) $orderResponse->json('data.sales_order.id');
        $lineId = (int) SalesOrderItem::query()->where('sales_order_id', $orderId)->value('id');

        $serial = SerialNumber::query()->create([
            'product_id' => $refs['product']->id,
            'serial_no' => 'DO-SERIAL-001',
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

        $reservation = $this->withHeader('Idempotency-Key', 'do-serial-reserve-001')
            ->postJson("/api/v1/sales/orders/{$orderId}/reserve", [
                'sales_order_item_id' => $lineId,
                'warehouse_id' => $refs['warehouse']->id,
                'quantity' => '1.000000',
                'serial_id' => $serial->id,
            ])->assertCreated();
        $reservationId = (int) $reservation->json('data.reservation.id');

        $delivery = $this->withHeader('Idempotency-Key', 'do-serial-create-001')
            ->postJson('/api/v1/sales/delivery-orders', [
                'sales_order_id' => $orderId,
                'warehouse_id' => $refs['warehouse']->id,
                'delivery_date' => '2026-12-12',
                'items' => [[
                    'sales_order_item_id' => $lineId,
                    'stock_reservation_id' => $reservationId,
                    'qty' => '1.000000',
                ]],
            ])->assertCreated();
        $deliveryId = (int) $delivery->json('data.delivery_order.id');

        $this->withHeader('Idempotency-Key', 'do-serial-post-001')
            ->postJson("/api/v1/sales/delivery-orders/{$deliveryId}/post")
            ->assertOk();

        $this->assertDatabaseHas('stock_balances', [
            'id' => $balance->id,
            'on_hand' => '0.000000',
            'reserved_quantity' => '0.000000',
        ]);
        $this->assertDatabaseHas('serial_numbers', ['id' => $serial->id, 'current_stock_dimension_id' => null]);
        $this->assertDatabaseHas('stock_reservations', [
            'id' => $reservationId,
            'qty_fulfilled' => '1.000000',
            'status' => 'fulfilled',
        ]);
        $this->assertDatabaseHas('stock_ledger', [
            'stock_dimension_id' => $dimension->id,
            'movement_type' => 'delivery_out',
            'qty_out' => '1.000000',
        ]);
    }

    public function test_delivery_order_post_fulfills_reservation_and_reduces_physical_stock_once(): void
    {
        $refs = $this->setupReferences();
        $this->actingAs($refs['user'], 'web');
        [$orderId, $lineId, $reservationId] = $this->createReservedSalesOrder($refs);

        $created = $this->withHeader('Idempotency-Key', 'do-create-001')
            ->postJson('/api/v1/sales/delivery-orders', [
                'sales_order_id' => $orderId,
                'warehouse_id' => $refs['warehouse']->id,
                'delivery_date' => '2026-12-12',
                'items' => [['sales_order_item_id' => $lineId, 'qty' => '3.000000']],
            ])->assertCreated()->assertJsonPath('data.delivery_order.status', 'draft');
        $deliveryOrderId = (int) $created->json('data.delivery_order.id');

        $posted = $this->withHeader('Idempotency-Key', 'do-post-001')
            ->postJson("/api/v1/sales/delivery-orders/{$deliveryOrderId}/post")
            ->assertOk()
            ->assertJsonPath('data.delivery_order.status', 'posted');

        $this->assertDatabaseHas('stock_balances', [
            'warehouse_id' => $refs['warehouse']->id, 'product_id' => $refs['product']->id,
            'on_hand' => '5.000000', 'reserved_quantity' => '2.000000',
        ]);
        $this->assertDatabaseHas('sales_order_items', [
            'id' => $lineId, 'qty_reserved' => '2.000000', 'qty_delivered' => '3.000000',
        ]);
        $this->assertDatabaseHas('stock_reservations', [
            'id' => $reservationId, 'qty_fulfilled' => '3.000000', 'status' => 'active',
        ]);
        $this->assertDatabaseHas('stock_ledger', [
            'source_type' => 'delivery_order', 'source_reference' => $posted->json('data.delivery_order.document_no'),
            'movement_type' => 'delivery_out', 'quantity_delta' => '-3.000000',
        ]);
        $this->assertDatabaseCount('stock_ledger', 1);
        $this->assertDatabaseHas('outbox_messages', ['event_type' => 'DeliveryOrderPosted', 'aggregate_type' => 'delivery_order']);

        $this->withHeader('Idempotency-Key', 'do-post-001')
            ->postJson("/api/v1/sales/delivery-orders/{$deliveryOrderId}/post")
            ->assertOk();
        $this->assertDatabaseCount('stock_ledger', 1);
    }

    public function test_delivery_order_cannot_exceed_active_reservation(): void
    {
        $refs = $this->setupReferences();
        $this->actingAs($refs['user'], 'web');
        [$orderId, $lineId] = $this->createReservedSalesOrder($refs);

        $this->withHeader('Idempotency-Key', 'do-create-over-reserve-001')
            ->postJson('/api/v1/sales/delivery-orders', [
                'sales_order_id' => $orderId,
                'warehouse_id' => $refs['warehouse']->id,
                'delivery_date' => '2026-12-12',
                'items' => [['sales_order_item_id' => $lineId, 'qty' => '6.000000']],
            ])->assertUnprocessable();

        $this->assertDatabaseCount('delivery_orders', 0);
        $this->assertDatabaseCount('stock_ledger', 0);
    }

    public function test_multi_item_delivery_post_rolls_back_all_prior_line_effects_when_a_later_line_fails(): void
    {
        $refs = $this->setupReferences();
        $this->actingAs($refs['user'], 'web');
        [$orderId, $firstLineId, $firstReservationId] = $this->createReservedSalesOrder($refs);

        $secondProduct = Product::query()->create([
            'public_id' => (string) Str::uuid(),
            'code' => 'DO-ITEM-2',
            'name' => 'Delivery Item 2',
            'category_id' => $refs['product']->category_id,
            'product_type' => 'stock',
            'base_unit_id' => $refs['unit']->id,
            'tracking_type' => 'none',
            'is_stock_item' => true,
            'is_purchasable' => true,
            'is_sellable' => true,
        ]);

        $secondLine = SalesOrderItem::query()->create([
            'sales_order_id' => $orderId,
            'line_no' => 2,
            'product_id' => $secondProduct->id,
            'qty_ordered' => '2.000000',
            'qty_reserved' => '0.000000',
            'qty_delivered' => '0.000000',
            'qty_invoiced' => '0.000000',
            'unit_id' => $refs['unit']->id,
            'unit_price' => '100.0000',
            'discount_rate' => '0.0000',
            'line_total' => '200.0000',
        ]);

        $secondBalance = $this->createStockBalance($refs['warehouse'], $secondProduct, $refs['user']->id, '2.000000');

        $secondReservationResponse = $this->withHeader('Idempotency-Key', 'do-reserve-second-line-001')
            ->postJson("/api/v1/sales/orders/{$orderId}/reserve", [
                'sales_order_item_id' => $secondLine->id,
                'warehouse_id' => $refs['warehouse']->id,
                'quantity' => '2.000000',
            ])->assertCreated();
        $secondReservationId = (int) $secondReservationResponse->json('data.reservation.id');

        $created = $this->withHeader('Idempotency-Key', 'do-multi-item-create-001')
            ->postJson('/api/v1/sales/delivery-orders', [
                'sales_order_id' => $orderId,
                'warehouse_id' => $refs['warehouse']->id,
                'delivery_date' => '2026-12-12',
                'items' => [
                    ['sales_order_item_id' => $firstLineId, 'qty' => '2.000000'],
                    ['sales_order_item_id' => $secondLine->id, 'qty' => '2.000000'],
                ],
            ])->assertCreated();

        $deliveryOrderId = (int) $created->json('data.delivery_order.id');
        $outboxCountBeforePost = OutboxMessage::query()->count();

        // Simulate the later line becoming unfulfillable after draft creation.
        $secondBalance->update(['on_hand' => '0.000000']);

        $this->withHeader('Idempotency-Key', 'do-multi-item-post-rollback-001')
            ->postJson("/api/v1/sales/delivery-orders/{$deliveryOrderId}/post")
            ->assertUnprocessable();

        $this->assertDatabaseHas('stock_balances', [
            'warehouse_id' => $refs['warehouse']->id,
            'product_id' => $refs['product']->id,
            'on_hand' => '8.000000',
            'reserved_quantity' => '5.000000',
        ]);
        $this->assertDatabaseHas('stock_balances', [
            'id' => $secondBalance->id,
            'on_hand' => '0.000000',
            'reserved_quantity' => '2.000000',
        ]);
        $this->assertDatabaseHas('sales_order_items', [
            'id' => $firstLineId,
            'qty_reserved' => '5.000000',
            'qty_delivered' => '0.000000',
        ]);
        $this->assertDatabaseHas('sales_order_items', [
            'id' => $secondLine->id,
            'qty_reserved' => '2.000000',
            'qty_delivered' => '0.000000',
        ]);
        $this->assertDatabaseHas('stock_reservations', [
            'id' => $firstReservationId,
            'qty_fulfilled' => '0.000000',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('stock_reservations', [
            'id' => $secondReservationId,
            'qty_fulfilled' => '0.000000',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('delivery_orders', ['id' => $deliveryOrderId, 'status' => 'draft']);
        $this->assertDatabaseCount('stock_ledger', 0);
        $this->assertSame($outboxCountBeforePost, OutboxMessage::query()->count());
    }

    public function test_multiple_draft_delivery_orders_cannot_overallocate_one_reservation(): void
    {
        $refs = $this->setupReferences();
        $this->actingAs($refs['user'], 'web');
        [$orderId, $lineId] = $this->createReservedSalesOrder($refs);

        $this->withHeader('Idempotency-Key', 'do-draft-first-001')
            ->postJson('/api/v1/sales/delivery-orders', [
                'sales_order_id' => $orderId,
                'warehouse_id' => $refs['warehouse']->id,
                'delivery_date' => '2026-12-12',
                'items' => [['sales_order_item_id' => $lineId, 'qty' => '3.000000']],
            ])->assertCreated();

        $this->withHeader('Idempotency-Key', 'do-draft-second-001')
            ->postJson('/api/v1/sales/delivery-orders', [
                'sales_order_id' => $orderId,
                'warehouse_id' => $refs['warehouse']->id,
                'delivery_date' => '2026-12-12',
                'items' => [['sales_order_item_id' => $lineId, 'qty' => '3.000000']],
            ])->assertUnprocessable();

        $this->assertDatabaseCount('delivery_orders', 1);
        $this->assertDatabaseCount('delivery_order_items', 1);
        $this->assertDatabaseCount('stock_ledger', 0);
    }

    public function test_reservation_cannot_be_released_below_existing_draft_delivery_allocations(): void
    {
        $refs = $this->setupReferences();
        $this->actingAs($refs['user'], 'web');
        [$orderId, $lineId, $reservationId] = $this->createReservedSalesOrder($refs);

        $this->withHeader('Idempotency-Key', 'do-draft-release-guard-001')
            ->postJson('/api/v1/sales/delivery-orders', [
                'sales_order_id' => $orderId,
                'warehouse_id' => $refs['warehouse']->id,
                'delivery_date' => '2026-12-12',
                'items' => [['sales_order_item_id' => $lineId, 'qty' => '3.000000']],
            ])->assertCreated();

        $this->withHeader('Idempotency-Key', 'do-release-conflict-001')
            ->postJson("/api/v1/inventory/reservations/{$reservationId}/release", ['quantity' => '3.000000'])
            ->assertUnprocessable();

        $this->assertDatabaseHas('stock_reservations', [
            'id' => $reservationId, 'qty_reserved' => '5.000000', 'qty_released' => '0.000000', 'status' => 'active',
        ]);
        $this->assertDatabaseHas('stock_balances', [
            'warehouse_id' => $refs['warehouse']->id, 'product_id' => $refs['product']->id,
            'on_hand' => '8.000000', 'reserved_quantity' => '5.000000',
        ]);
    }

}
