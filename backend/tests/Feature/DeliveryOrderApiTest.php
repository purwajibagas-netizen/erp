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
use App\Models\Supplier;
use App\Models\SupplierGroup;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseInvoiceItem;
use App\Models\InventoryReceiptCostResolution;
use App\Models\InventoryCostLayer;
use App\Models\StockLedger;
use App\Models\InventoryCostConsumption;
use App\Models\InventoryCostLayerMovement;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class DeliveryOrderApiTest extends TestCase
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

    private function createFifoSerialCostLayer(array $refs, int $dimensionId, string $prefix): InventoryCostLayer
    {
        $supplierGroup = SupplierGroup::create(['code' => $prefix.'-GRP', 'name' => $prefix.' Supplier Group']);
        $supplier = Supplier::create(['code' => $prefix.'-SUP', 'name' => $prefix.' Supplier', 'supplier_group_id' => $supplierGroup->id]);
        $po = PurchaseOrder::create([
            'document_no' => $prefix.'-PO', 'branch_id' => $refs['branch']->id, 'supplier_id' => $supplier->id,
            'order_date' => '2026-12-12', 'expected_date' => '2026-12-20', 'currency_id' => $refs['currency']->id,
            'exchange_rate' => '1.00000000', 'status' => 'received', 'subtotal' => '10.0000', 'tax_total' => '0.0000',
            'grand_total' => '10.0000', 'created_by' => $refs['user']->id,
        ]);
        $poItem = PurchaseOrderItem::create([
            'purchase_order_id' => $po->id, 'line_no' => 1, 'product_id' => $refs['product']->id,
            'qty_ordered' => '1.000000', 'qty_received' => '1.000000', 'qty_invoiced' => '1.000000',
            'unit_id' => $refs['unit']->id, 'unit_price' => '10.0000', 'discount_rate' => '0.0000', 'line_total' => '10.0000',
        ]);
        $gr = GoodsReceipt::create([
            'document_no' => $prefix.'-GR', 'purchase_order_id' => $po->id, 'branch_id' => $refs['branch']->id,
            'warehouse_id' => $refs['warehouse']->id, 'received_at' => '2026-12-12', 'status' => 'posted',
            'created_by' => $refs['user']->id,
        ]);
        $grItem = GoodsReceiptItem::create([
            'goods_receipt_id' => $gr->id, 'purchase_order_item_id' => $poItem->id, 'product_id' => $refs['product']->id,
            'unit_id' => $refs['unit']->id, 'stock_dimension_id' => $dimensionId, 'qty_received' => '1.000000',
            'valuation_status' => 'resolved', 'valuation_resolved_qty' => '1.000000',
        ]);
        $invoice = PurchaseInvoice::create([
            'document_no' => $prefix.'-INV', 'branch_id' => $refs['branch']->id, 'supplier_id' => $supplier->id,
            'supplier_invoice_no' => $prefix.'-SUP-INV', 'invoice_date' => '2026-12-12', 'due_date' => '2027-01-12',
            'currency_id' => $refs['currency']->id, 'exchange_rate' => '1.00000000', 'status' => 'posted',
            'matching_status' => 'matched', 'subtotal' => '10.0000', 'tax_total' => '0.0000', 'grand_total' => '10.0000',
            'posted_at' => now(), 'created_by' => $refs['user']->id,
        ]);
        $invoiceItem = PurchaseInvoiceItem::create([
            'purchase_invoice_id' => $invoice->id, 'line_no' => 1, 'product_id' => $refs['product']->id,
            'unit_id' => $refs['unit']->id, 'qty' => '1.000000', 'unit_price' => '10.0000', 'line_total' => '10.0000',
        ]);
        $resolution = InventoryReceiptCostResolution::create([
            'goods_receipt_item_id' => $grItem->id, 'purchase_invoice_item_id' => $invoiceItem->id,
            'currency_id' => $refs['currency']->id, 'exchange_rate_snapshot' => '1.00000000', 'resolved_quantity' => '1.000000',
            'source_goods_amount' => '10.0000', 'base_goods_amount' => '10.0000', 'base_total_cost' => '10.0000',
            'allocation_basis' => 'matched_quantity', 'allocation_evidence' => ['test_fixture' => true],
            'resolver_version' => 1, 'resolved_by' => $refs['user']->id, 'resolved_at' => now(),
        ]);
        $receiptLedger = StockLedger::create([
            'event_id' => (string) Str::uuid(), 'transaction_uuid' => (string) Str::uuid(),
            'branch_id' => $refs['branch']->id, 'stock_dimension_id' => $dimensionId,
            'warehouse_id' => $refs['warehouse']->id, 'product_id' => $refs['product']->id,
            'movement_type' => 'goods_receipt', 'quantity_delta' => '1.000000', 'qty_in' => '1.000000', 'qty_out' => '0.000000',
            'source_type' => 'goods_receipt', 'source_id' => $gr->id, 'source_line_id' => $grItem->id,
            'reason' => 'FIFO serial receipt fixture', 'created_by' => $refs['user']->id,
            'occurred_at' => now(), 'transaction_date' => now(), 'posted_at' => now(),
        ]);
        $layer = InventoryCostLayer::create([
            'receipt_cost_resolution_id' => $resolution->id, 'goods_receipt_item_id' => $grItem->id,
            'stock_dimension_id' => $dimensionId, 'product_id' => $refs['product']->id, 'branch_id' => $refs['branch']->id,
            'warehouse_id' => $refs['warehouse']->id, 'layer_date' => '2026-12-12 10:00:00',
            'received_quantity' => '1.000000', 'remaining_quantity' => '1.000000',
            'unit_cost_base' => '10.000000', 'original_total_cost_base' => '10.0000', 'status' => 'open',
        ]);
        InventoryCostLayerMovement::create([
            'event_id' => (string) Str::uuid(), 'cost_layer_id' => $layer->id, 'stock_ledger_id' => $receiptLedger->id,
            'movement_type' => 'receipt', 'quantity_in' => '1.000000', 'quantity_out' => '0.000000',
            'unit_cost_base' => '10.000000', 'total_cost_base' => '10.0000',
            'source_type' => 'purchase_invoice', 'source_id' => $invoice->id, 'source_line_id' => $invoiceItem->id,
            'created_by' => $refs['user']->id, 'occurred_at' => now(),
        ]);

        return $layer;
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




    public function test_delivery_order_post_consumes_resolved_fifo_layer_and_writes_ledger_cost_end_to_end(): void
    {
        $refs = $this->setupReferences();
        $this->actingAs($refs['user'], 'web');
        [$orderId, $lineId, $reservationId] = $this->createReservedSalesOrder($refs);
        $balance = StockBalance::query()->where('product_id', $refs['product']->id)->firstOrFail();
        $dimensionId = (int) $balance->stock_dimension_id;

        $supplierGroup = SupplierGroup::create(['code' => 'DO-VAL-GRP', 'name' => 'DO Valuation Supplier']);
        $supplier = Supplier::create(['code' => 'DO-VAL-SUP', 'name' => 'DO Valuation Supplier', 'supplier_group_id' => $supplierGroup->id]);
        $po = PurchaseOrder::create([
            'document_no' => 'DO-VAL-PO', 'branch_id' => $refs['branch']->id, 'supplier_id' => $supplier->id,
            'order_date' => '2026-12-12', 'expected_date' => '2026-12-20', 'currency_id' => $refs['currency']->id,
            'exchange_rate' => '1.00000000', 'status' => 'received', 'subtotal' => '50.0000', 'tax_total' => '0.0000',
            'grand_total' => '50.0000', 'created_by' => $refs['user']->id,
        ]);
        $poItem = PurchaseOrderItem::create([
            'purchase_order_id' => $po->id, 'line_no' => 1, 'product_id' => $refs['product']->id,
            'qty_ordered' => '5.000000', 'qty_received' => '5.000000', 'qty_invoiced' => '5.000000',
            'unit_id' => $refs['unit']->id, 'unit_price' => '10.0000', 'discount_rate' => '0.0000', 'line_total' => '50.0000',
        ]);
        $gr = GoodsReceipt::create([
            'document_no' => 'DO-VAL-GR', 'purchase_order_id' => $po->id, 'branch_id' => $refs['branch']->id,
            'warehouse_id' => $refs['warehouse']->id, 'received_at' => '2026-12-12', 'status' => 'posted', 'created_by' => $refs['user']->id,
        ]);
        $grItem = GoodsReceiptItem::create([
            'goods_receipt_id' => $gr->id, 'purchase_order_item_id' => $poItem->id, 'product_id' => $refs['product']->id,
            'unit_id' => $refs['unit']->id, 'stock_dimension_id' => $dimensionId, 'qty_received' => '5.000000',
            'valuation_status' => 'resolved', 'valuation_resolved_qty' => '5.000000',
        ]);
        $invoice = PurchaseInvoice::create([
            'document_no' => 'DO-VAL-INV', 'branch_id' => $refs['branch']->id, 'supplier_id' => $supplier->id,
            'supplier_invoice_no' => 'DO-VAL-SUP-INV', 'invoice_date' => '2026-12-12', 'due_date' => '2027-01-12',
            'currency_id' => $refs['currency']->id, 'exchange_rate' => '1.00000000', 'status' => 'posted',
            'matching_status' => 'matched', 'subtotal' => '50.0000', 'tax_total' => '0.0000', 'grand_total' => '50.0000',
            'posted_at' => now(), 'created_by' => $refs['user']->id,
        ]);
        $invoiceItem = PurchaseInvoiceItem::create([
            'purchase_invoice_id' => $invoice->id, 'line_no' => 1, 'product_id' => $refs['product']->id,
            'unit_id' => $refs['unit']->id, 'qty' => '5.000000', 'unit_price' => '10.0000', 'line_total' => '50.0000',
        ]);
        $resolution = InventoryReceiptCostResolution::create([
            'goods_receipt_item_id' => $grItem->id, 'purchase_invoice_item_id' => $invoiceItem->id,
            'currency_id' => $refs['currency']->id, 'exchange_rate_snapshot' => '1.00000000', 'resolved_quantity' => '5.000000',
            'source_goods_amount' => '50.0000', 'base_goods_amount' => '50.0000', 'base_total_cost' => '50.0000',
            'allocation_basis' => 'matched_quantity', 'allocation_evidence' => ['test_fixture' => true],
            'resolver_version' => 1, 'resolved_by' => $refs['user']->id, 'resolved_at' => now(),
        ]);
        $layer = InventoryCostLayer::create([
            'receipt_cost_resolution_id' => $resolution->id, 'goods_receipt_item_id' => $grItem->id,
            'stock_dimension_id' => $dimensionId, 'product_id' => $refs['product']->id, 'branch_id' => $refs['branch']->id,
            'warehouse_id' => $refs['warehouse']->id, 'layer_date' => '2026-12-12 10:00:00',
            'received_quantity' => '5.000000', 'remaining_quantity' => '5.000000',
            'unit_cost_base' => '10.000000', 'original_total_cost_base' => '50.0000', 'status' => 'open',
        ]);

        $delivery = $this->withHeader('Idempotency-Key', 'do-fifo-e2e-create')
            ->postJson('/api/v1/sales/delivery-orders', [
                'sales_order_id' => $orderId, 'warehouse_id' => $refs['warehouse']->id, 'delivery_date' => '2026-12-12',
                'items' => [['sales_order_item_id' => $lineId, 'stock_reservation_id' => $reservationId, 'qty' => '5.000000']],
            ])->assertCreated();
        $deliveryId = (int) $delivery->json('data.delivery_order.id');
        $this->withHeader('Idempotency-Key', 'do-fifo-e2e-post')
            ->postJson("/api/v1/sales/delivery-orders/{$deliveryId}/post")
            ->assertOk();

        $ledger = StockLedger::query()->where('source_type', 'delivery_order')->where('source_id', $deliveryId)->firstOrFail();
        $this->assertSame('50.0000', $ledger->total_cost);
        $this->assertSame('10.000000', $ledger->unit_cost);
        $this->assertSame('0.000000', $layer->fresh()->remaining_quantity);
        $this->assertSame('depleted', $layer->fresh()->status);
        $this->assertDatabaseHas('inventory_cost_consumptions', [
            'stock_ledger_id' => $ledger->id, 'cost_layer_id' => $layer->id,
            'consumed_quantity' => '5.000000', 'total_cost_base' => '50.0000',
        ]);
        $this->assertDatabaseHas('inventory_cost_layer_movements', [
            'stock_ledger_id' => $ledger->id, 'cost_layer_id' => $layer->id,
            'movement_type' => 'delivery_out', 'quantity_out' => '5.000000', 'source_id' => $deliveryId,
        ]);
    }
    public function test_delivery_order_post_consumes_mwa_average_and_updates_warehouse_product_balance(): void
    {
        $refs = $this->setupReferences();
        $refs['product']->update(['valuation_method' => 'mwa']);
        $this->actingAs($refs['user'], 'web');
        [$orderId, $lineId, $reservationId] = $this->createReservedSalesOrder($refs);

        $service = app(\App\Services\Inventory\MwaValuationService::class);
        $service->receive((int) $refs['warehouse']->id, (int) $refs['product']->id, '8.000000', '80.0000', (int) $refs['user']->id, 'test_opening', 101, null);

        $delivery = $this->withHeader('Idempotency-Key', 'do-mwa-e2e-create')
            ->postJson('/api/v1/sales/delivery-orders', [
                'sales_order_id' => $orderId, 'warehouse_id' => $refs['warehouse']->id, 'delivery_date' => '2026-12-12',
                'items' => [['sales_order_item_id' => $lineId, 'stock_reservation_id' => $reservationId, 'qty' => '5.000000']],
            ])->assertCreated();
        $deliveryId = (int) $delivery->json('data.delivery_order.id');
        $this->withHeader('Idempotency-Key', 'do-mwa-e2e-post')
            ->postJson("/api/v1/sales/delivery-orders/{$deliveryId}/post")->assertOk();

        $ledger = StockLedger::query()->where('source_type', 'delivery_order')->where('source_id', $deliveryId)->firstOrFail();
        $balance = \App\Models\InventoryMwaBalance::query()->where('warehouse_id', $refs['warehouse']->id)->where('product_id', $refs['product']->id)->firstOrFail();
        $this->assertSame('10.000000', $ledger->unit_cost);
        $this->assertSame('50.0000', $ledger->total_cost);
        $this->assertSame('3.000000', $balance->quantity_on_hand);
        $this->assertSame('30.0000', $balance->inventory_value_base);
        $this->assertDatabaseHas('inventory_mwa_movements', [
            'stock_ledger_id' => $ledger->id, 'movement_type' => 'delivery_out',
            'quantity_out' => '5.000000', 'total_cost_base' => '50.0000',
        ]);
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
        $balance = $this->createStockBalance($refs['warehouse'], $refs['product'], $refs['user']->id, '2.000000', '0.000000', $batch->id);
        $dimension = \App\Models\StockDimension::query()->findOrFail($balance->stock_dimension_id);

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

    public function test_delivery_order_consumes_the_resolved_fifo_layer_for_the_reserved_serial(): void
    {
        $refs = $this->setupReferences();
        $refs['product']->update(['tracking_type' => 'serial', 'valuation_method' => 'fifo']);
        $this->actingAs($refs['user'], 'web');

        $order = $this->withHeader('Idempotency-Key', 'do-fifo-serial-order')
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
        $orderId = (int) $order->json('data.sales_order.id');
        $lineId = (int) SalesOrderItem::query()->where('sales_order_id', $orderId)->value('id');

        $serial = SerialNumber::query()->create(['product_id' => $refs['product']->id, 'serial_no' => 'DO-FIFO-SERIAL-001']);
        $dimension = app(\App\Services\Inventory\StockDimensionService::class)->getOrCreate(
            $refs['warehouse'], (int) $refs['product']->id, null, (int) $refs['user']->id, serialId: (int) $serial->id,
        );
        $serial->update(['current_stock_dimension_id' => $dimension->id]);
        $balance = StockBalance::query()->create([
            'stock_dimension_id' => $dimension->id, 'warehouse_id' => $refs['warehouse']->id,
            'product_id' => $refs['product']->id, 'variant_id' => null, 'variant_key' => 0, 'on_hand' => '1.000000',
        ]);
        $layer = $this->createFifoSerialCostLayer($refs, (int) $dimension->id, 'DO-FIFO-SERIAL');

        $reservation = $this->withHeader('Idempotency-Key', 'do-fifo-serial-reserve')
            ->postJson("/api/v1/sales/orders/{$orderId}/reserve", [
                'sales_order_item_id' => $lineId, 'warehouse_id' => $refs['warehouse']->id,
                'quantity' => '1.000000', 'serial_id' => $serial->id,
            ])->assertCreated();
        $reservationId = (int) $reservation->json('data.reservation.id');

        $delivery = $this->withHeader('Idempotency-Key', 'do-fifo-serial-create')
            ->postJson('/api/v1/sales/delivery-orders', [
                'sales_order_id' => $orderId, 'warehouse_id' => $refs['warehouse']->id, 'delivery_date' => '2026-12-12',
                'items' => [['sales_order_item_id' => $lineId, 'stock_reservation_id' => $reservationId, 'qty' => '1.000000']],
            ])->assertCreated();
        $deliveryId = (int) $delivery->json('data.delivery_order.id');

        $this->withHeader('Idempotency-Key', 'do-fifo-serial-post')
            ->postJson("/api/v1/sales/delivery-orders/{$deliveryId}/post")
            ->assertOk();

        $ledger = StockLedger::query()->where('source_type', 'delivery_order')->where('source_id', $deliveryId)->firstOrFail();
        $this->assertSame('10.0000', $ledger->total_cost);
        $this->assertSame('10.000000', $ledger->unit_cost);
        $this->assertSame('0.000000', $layer->fresh()->remaining_quantity);
        $this->assertSame('depleted', $layer->fresh()->status);
        $this->assertDatabaseHas('inventory_cost_consumptions', [
            'stock_ledger_id' => $ledger->id, 'cost_layer_id' => $layer->id,
            'consumed_quantity' => '1.000000', 'total_cost_base' => '10.0000',
        ]);
        $this->assertDatabaseHas('inventory_cost_layer_movements', [
            'stock_ledger_id' => $ledger->id, 'cost_layer_id' => $layer->id,
            'movement_type' => 'delivery_out', 'quantity_out' => '1.000000',
            'total_cost_base' => '10.0000', 'source_id' => $deliveryId,
        ]);
        $this->assertDatabaseHas('stock_balances', ['id' => $balance->id, 'on_hand' => '0.000000', 'reserved_quantity' => '0.000000']);
        $this->assertDatabaseHas('serial_numbers', ['id' => $serial->id, 'current_stock_dimension_id' => null]);
        $this->assertDatabaseHas('stock_reservations', ['id' => $reservationId, 'qty_fulfilled' => '1.000000', 'status' => 'fulfilled']);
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
