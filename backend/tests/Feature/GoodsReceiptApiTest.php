<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Currency;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Role;
use App\Models\SerialNumber;
use App\Models\Supplier;
use App\Models\SupplierGroup;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class GoodsReceiptApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_goods_receipt_posts_stock_and_updates_purchase_order_received_quantity(): void
    {
        $user = User::create(['name' => 'Receiver', 'email' => 'receiver@example.test', 'password' => 'StrongPassword!123']);
        $role = Role::create(['code' => 'RECEIVING_OPERATOR', 'name' => 'Receiving Operator']);
        foreach (['purchasing.receipts.view', 'purchasing.receipts.manage'] as $code) {
            $role->permissions()->attach(Permission::create(['code' => $code, 'name' => $code, 'module' => 'purchasing']));
        }
        $user->roles()->attach($role, ['assigned_at' => now()]);

        $branch = Branch::create(['code' => 'JKT', 'name' => 'Jakarta']);
        $warehouse = Warehouse::create(['branch_id' => $branch->id, 'code' => 'MAIN', 'name' => 'Gudang Utama']);
        $user->branchAccess()->attach($branch);
        $user->warehouseAccess()->attach($warehouse);
        $currency = Currency::create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 0]);
        $unit = Unit::create(['code' => 'PCS', 'name' => 'Pieces', 'unit_type' => 'quantity', 'decimal_places' => 0]);
        $category = ProductCategory::create(['code' => 'GENERAL', 'name' => 'General']);
        $product = Product::create([
            'public_id' => (string) Str::uuid(), 'code' => 'ITEM-GR', 'name' => 'Receipt Item',
            'category_id' => $category->id, 'product_type' => 'stock', 'base_unit_id' => $unit->id,
            'tracking_type' => 'none', 'is_stock_item' => true, 'is_purchasable' => true, 'is_sellable' => true,
        ]);
        $supplierGroup = SupplierGroup::create(['code' => 'LOCAL', 'name' => 'Local']);
        $supplier = Supplier::create(['code' => 'SUP-GR', 'name' => 'Supplier', 'supplier_group_id' => $supplierGroup->id]);
        $order = PurchaseOrder::create([
            'document_no' => 'PO-GR-001', 'branch_id' => $branch->id, 'supplier_id' => $supplier->id,
            'order_date' => '2026-12-11', 'expected_date' => '2026-12-12', 'currency_id' => $currency->id,
            'exchange_rate' => 1, 'status' => 'approved', 'subtotal' => 100, 'tax_total' => 0,
            'grand_total' => 100, 'created_by' => $user->id,
        ]);
        $line = PurchaseOrderItem::create([
            'purchase_order_id' => $order->id, 'line_no' => 1, 'product_id' => $product->id,
            'qty_ordered' => '10.000000', 'qty_received' => '0.000000', 'qty_invoiced' => '0.000000',
            'unit_id' => $unit->id, 'unit_price' => '10.0000', 'discount_rate' => '0.0000', 'line_total' => '100.0000',
        ]);

        $receiptResponse = $this->actingAs($user, 'web')->withHeader('Idempotency-Key', 'goods-receipt-0001')
            ->postJson('/api/v1/purchasing/goods-receipts', [
                'purchase_order_id' => $order->id, 'warehouse_id' => $warehouse->id, 'received_at' => '2026-12-12',
                'items' => [['purchase_order_item_id' => $line->id, 'qty_received' => '4.000000']],
            ]);
        $receiptResponse->assertCreated()->assertJsonPath('data.goods_receipt.status', 'posted');
        $receiptId = (int) $receiptResponse->json('data.goods_receipt.id');

        $this->assertDatabaseHas('purchase_order_items', ['id' => $line->id, 'qty_received' => '4.000000']);
        $this->assertDatabaseHas('goods_receipt_items', ['goods_receipt_id' => $receiptId, 'valuation_status' => 'pending', 'valuation_resolved_qty' => '0.000000']);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'valuation_method' => 'fifo']);
        $this->assertDatabaseHas('purchase_orders', ['id' => $order->id, 'status' => 'partially_received']);
        $this->assertDatabaseHas('stock_balances', ['warehouse_id' => $warehouse->id, 'product_id' => $product->id, 'on_hand' => '4.000000']);
        $this->assertDatabaseHas('stock_ledger', ['movement_type' => 'goods_receipt', 'quantity_delta' => '4.000000']);
        $this->assertDatabaseCount('goods_receipts', 1);
        $this->assertDatabaseCount('stock_ledger', 1);
        $this->assertDatabaseCount('outbox_messages', 1);

        // Replaying the same idempotency key must not post the same receipt twice.
        $this->withHeader('Idempotency-Key', 'goods-receipt-0001')
            ->postJson('/api/v1/purchasing/goods-receipts', [
                'purchase_order_id' => $order->id, 'warehouse_id' => $warehouse->id, 'received_at' => '2026-12-12',
                'items' => [['purchase_order_item_id' => $line->id, 'qty_received' => '4.000000']],
            ])->assertCreated();

        $this->assertDatabaseCount('goods_receipts', 1);
        $this->assertDatabaseCount('stock_ledger', 1);
        $this->assertDatabaseCount('outbox_messages', 1);
        $this->assertDatabaseHas('stock_balances', [
            'warehouse_id' => $warehouse->id, 'product_id' => $product->id, 'on_hand' => '4.000000',
        ]);

        // A subsequent receipt can complete the remaining six units.
        $this->withHeader('Idempotency-Key', 'goods-receipt-0002')
            ->postJson('/api/v1/purchasing/goods-receipts', [
                'purchase_order_id' => $order->id, 'warehouse_id' => $warehouse->id, 'received_at' => '2026-12-12',
                'items' => [['purchase_order_item_id' => $line->id, 'qty_received' => '6.000000']],
            ])->assertCreated()->assertJsonPath('data.goods_receipt.status', 'posted');

        $this->assertDatabaseHas('purchase_order_items', ['id' => $line->id, 'qty_received' => '10.000000']);
        $this->assertDatabaseHas('purchase_orders', ['id' => $order->id, 'status' => 'received']);
        $this->assertDatabaseHas('stock_balances', [
            'warehouse_id' => $warehouse->id, 'product_id' => $product->id, 'on_hand' => '10.000000',
        ]);
        $this->assertDatabaseCount('goods_receipts', 2);
        $this->assertDatabaseCount('stock_ledger', 2);
        $this->assertDatabaseCount('outbox_messages', 2);
    }

    public function test_goods_receipt_rejects_quantity_above_purchase_order_outstanding(): void
    {
        $user = User::create(['name' => 'Receiver', 'email' => 'over-receiver@example.test', 'password' => 'StrongPassword!123']);
        $role = Role::create(['code' => 'OVER_RECEIVING_OPERATOR', 'name' => 'Over Receiving Operator']);
        foreach (['purchasing.receipts.view', 'purchasing.receipts.manage'] as $code) {
            $role->permissions()->attach(Permission::create(['code' => $code, 'name' => $code, 'module' => 'purchasing']));
        }
        $user->roles()->attach($role, ['assigned_at' => now()]);
        $branch = Branch::create(['code' => 'SBY', 'name' => 'Surabaya']);
        $warehouse = Warehouse::create(['branch_id' => $branch->id, 'code' => 'MAIN', 'name' => 'Gudang Utama']);
        $user->branchAccess()->attach($branch);
        $user->warehouseAccess()->attach($warehouse);
        $currency = Currency::create(['code' => 'USD', 'name' => 'US Dollar', 'decimal_places' => 2]);
        $unit = Unit::create(['code' => 'PCS', 'name' => 'Pieces', 'unit_type' => 'quantity', 'decimal_places' => 0]);
        $category = ProductCategory::create(['code' => 'GENERAL', 'name' => 'General']);
        $product = Product::create([
            'public_id' => (string) Str::uuid(), 'code' => 'ITEM-OVER', 'name' => 'Over Receipt Item',
            'category_id' => $category->id, 'product_type' => 'stock', 'base_unit_id' => $unit->id,
            'tracking_type' => 'none', 'is_stock_item' => true, 'is_purchasable' => true, 'is_sellable' => true,
        ]);
        $supplierGroup = SupplierGroup::create(['code' => 'LOCAL', 'name' => 'Local']);
        $supplier = Supplier::create(['code' => 'SUP-OVER', 'name' => 'Supplier', 'supplier_group_id' => $supplierGroup->id]);
        $order = PurchaseOrder::create([
            'document_no' => 'PO-OVER-001', 'branch_id' => $branch->id, 'supplier_id' => $supplier->id,
            'order_date' => '2026-12-11', 'expected_date' => '2026-12-12', 'currency_id' => $currency->id,
            'exchange_rate' => 1, 'status' => 'approved', 'subtotal' => 10, 'tax_total' => 0,
            'grand_total' => 10, 'created_by' => $user->id,
        ]);
        $line = PurchaseOrderItem::create([
            'purchase_order_id' => $order->id, 'line_no' => 1, 'product_id' => $product->id,
            'qty_ordered' => '1.000000', 'qty_received' => '0.000000', 'qty_invoiced' => '0.000000',
            'unit_id' => $unit->id, 'unit_price' => '10.0000', 'discount_rate' => '0.0000', 'line_total' => '10.0000',
        ]);

        $this->actingAs($user, 'web')->withHeader('Idempotency-Key', 'goods-receipt-over-0001')
            ->postJson('/api/v1/purchasing/goods-receipts', [
                'purchase_order_id' => $order->id, 'warehouse_id' => $warehouse->id, 'received_at' => '2026-12-12',
                'items' => [['purchase_order_item_id' => $line->id, 'qty_received' => '1.000001']],
            ])->assertUnprocessable();

        $this->assertDatabaseCount('goods_receipts', 0);
        $this->assertDatabaseCount('stock_ledger', 0);
        $this->assertDatabaseHas('purchase_order_items', ['id' => $line->id, 'qty_received' => '0.000000']);
    }


    public function test_goods_receipt_posts_each_serial_as_a_distinct_stock_dimension(): void
    {
        $user = User::create(['name' => 'Serial Receiver', 'email' => 'serial-receiver@example.test', 'password' => 'StrongPassword!123']);
        $role = Role::create(['code' => 'SERIAL_RECEIVING_OPERATOR', 'name' => 'Serial Receiving Operator']);
        foreach (['purchasing.receipts.view', 'purchasing.receipts.manage'] as $code) {
            $role->permissions()->attach(Permission::create(['code' => $code, 'name' => $code, 'module' => 'purchasing']));
        }
        $user->roles()->attach($role, ['assigned_at' => now()]);
        $branch = Branch::create(['code' => 'SRL', 'name' => 'Serial Branch']);
        $warehouse = Warehouse::create(['branch_id' => $branch->id, 'code' => 'SRL-MAIN', 'name' => 'Serial Warehouse']);
        $user->branchAccess()->attach($branch);
        $user->warehouseAccess()->attach($warehouse);
        $currency = Currency::create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 0]);
        $unit = Unit::create(['code' => 'PCS', 'name' => 'Pieces', 'unit_type' => 'quantity', 'decimal_places' => 0]);
        $category = ProductCategory::create(['code' => 'SERIAL', 'name' => 'Serial']);
        $product = Product::create([
            'public_id' => (string) Str::uuid(), 'code' => 'SERIAL-GR', 'name' => 'Serial Receipt Item',
            'category_id' => $category->id, 'product_type' => 'stock', 'base_unit_id' => $unit->id,
            'tracking_type' => 'serial', 'is_stock_item' => true, 'is_purchasable' => true, 'is_sellable' => true,
        ]);
        $supplierGroup = SupplierGroup::create(['code' => 'SERIAL-LOCAL', 'name' => 'Serial Local']);
        $supplier = Supplier::create(['code' => 'SUP-SERIAL', 'name' => 'Serial Supplier', 'supplier_group_id' => $supplierGroup->id]);
        $order = PurchaseOrder::create([
            'document_no' => 'PO-SERIAL-001', 'branch_id' => $branch->id, 'supplier_id' => $supplier->id,
            'order_date' => '2026-12-11', 'expected_date' => '2026-12-12', 'currency_id' => $currency->id,
            'exchange_rate' => 1, 'status' => 'approved', 'subtotal' => 300, 'tax_total' => 0,
            'grand_total' => 300, 'created_by' => $user->id,
        ]);
        $line = PurchaseOrderItem::create([
            'purchase_order_id' => $order->id, 'line_no' => 1, 'product_id' => $product->id,
            'qty_ordered' => '3.000000', 'qty_received' => '0.000000', 'qty_invoiced' => '0.000000',
            'unit_id' => $unit->id, 'unit_price' => '100.0000', 'discount_rate' => '0.0000', 'line_total' => '300.0000',
        ]);
        $location = \App\Models\WarehouseLocation::query()->create([
            'warehouse_id' => $warehouse->id,
            'code' => 'SER-BIN-01',
            'name' => 'Serial Bin 01',
            'location_type' => 'bin',
            'is_active' => true,
        ]);
        $serialOne = SerialNumber::create(['product_id' => $product->id, 'serial_no' => 'SER-GR-001']);
        $serialTwo = SerialNumber::create(['product_id' => $product->id, 'serial_no' => 'SER-GR-002']);

        $this->actingAs($user, 'web')->withHeader('Idempotency-Key', 'goods-receipt-serial-001')
            ->postJson('/api/v1/purchasing/goods-receipts', [
                'purchase_order_id' => $order->id,
                'warehouse_id' => $warehouse->id,
                'received_at' => '2026-12-12',
                'items' => [[
                    'purchase_order_item_id' => $line->id,
                    'qty_received' => '2.000000',
                    'serial_ids' => [$serialOne->id],
                ]],
            ])->assertUnprocessable()->assertJsonValidationErrors(['items']);

        $this->assertDatabaseCount('goods_receipts', 0);
        $this->assertDatabaseCount('stock_ledger', 0);
        $this->assertDatabaseHas('serial_numbers', ['id' => $serialOne->id, 'current_stock_dimension_id' => null]);

        $this->withHeader('Idempotency-Key', 'goods-receipt-serial-002')
            ->postJson('/api/v1/purchasing/goods-receipts', [
                'purchase_order_id' => $order->id,
                'warehouse_id' => $warehouse->id,
                'received_at' => '2026-12-12',
                'items' => [[
                    'purchase_order_item_id' => $line->id,
                    'qty_received' => '2.000000',
                    'location_id' => $location->id,
                    'serial_ids' => [$serialOne->id, $serialTwo->id],
                ]],
            ])->assertCreated()->assertJsonPath('data.goods_receipt.status', 'posted');

        $this->assertDatabaseHas('purchase_order_items', ['id' => $line->id, 'qty_received' => '2.000000']);
        $this->assertDatabaseCount('goods_receipt_items', 1);
        $this->assertDatabaseCount('goods_receipt_item_serials', 2);
        $this->assertDatabaseCount('stock_dimensions', 2);
        $this->assertDatabaseHas('stock_dimensions', ['serial_id' => $serialOne->id, 'location_id' => $location->id]);
        $this->assertDatabaseHas('stock_dimensions', ['serial_id' => $serialTwo->id, 'location_id' => $location->id]);
        $this->assertDatabaseCount('stock_ledger', 2);
        $this->assertDatabaseCount('stock_balances', 2);
        $this->assertDatabaseHas('serial_numbers', ['id' => $serialOne->id]);
        $this->assertNotNull(SerialNumber::query()->findOrFail($serialOne->id)->current_stock_dimension_id);
        $this->assertNotNull(SerialNumber::query()->findOrFail($serialTwo->id)->current_stock_dimension_id);

        $this->withHeader('Idempotency-Key', 'goods-receipt-serial-003')
            ->postJson('/api/v1/purchasing/goods-receipts', [
                'purchase_order_id' => $order->id,
                'warehouse_id' => $warehouse->id,
                'received_at' => '2026-12-12',
                'items' => [[
                    'purchase_order_item_id' => $line->id,
                    'qty_received' => '1.000000',
                    'serial_ids' => [$serialOne->id],
                ]],
            ])->assertUnprocessable()->assertJsonValidationErrors(['items']);

        $this->assertDatabaseCount('goods_receipts', 1);
        $this->assertDatabaseCount('stock_ledger', 2);
    }

}
