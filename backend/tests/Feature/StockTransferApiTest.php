<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Currency;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\InventoryCostLayer;
use App\Models\InventoryCostLayerMovement;
use App\Models\InventoryReceiptCostResolution;
use App\Models\Permission;
use App\Models\Product;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseInvoiceItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\StockLedger;
use App\Models\Supplier;
use App\Models\SupplierGroup;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\SerialNumber;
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

    private function createFifoSerialCostLayer(array $refs, int $dimensionId): InventoryCostLayer
    {
        $currency = Currency::create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 0]);
        $unit = Unit::query()->findOrFail($refs['product']->base_unit_id);
        $supplierGroup = SupplierGroup::create(['code' => 'TR-FIFO-GRP', 'name' => 'Transfer FIFO Supplier Group']);
        $supplier = Supplier::create(['code' => 'TR-FIFO-SUP', 'name' => 'Transfer FIFO Supplier', 'supplier_group_id' => $supplierGroup->id]);
        $po = PurchaseOrder::create([
            'document_no' => 'TR-FIFO-PO', 'branch_id' => $refs['source']->branch_id, 'supplier_id' => $supplier->id,
            'order_date' => '2026-12-12', 'expected_date' => '2026-12-20', 'currency_id' => $currency->id,
            'exchange_rate' => '1.00000000', 'status' => 'received', 'subtotal' => '10.0000', 'tax_total' => '0.0000',
            'grand_total' => '10.0000', 'created_by' => $refs['user']->id,
        ]);
        $poItem = PurchaseOrderItem::create([
            'purchase_order_id' => $po->id, 'line_no' => 1, 'product_id' => $refs['product']->id,
            'qty_ordered' => '1.000000', 'qty_received' => '1.000000', 'qty_invoiced' => '1.000000',
            'unit_id' => $unit->id, 'unit_price' => '10.0000', 'discount_rate' => '0.0000', 'line_total' => '10.0000',
        ]);
        $gr = GoodsReceipt::create([
            'document_no' => 'TR-FIFO-GR', 'purchase_order_id' => $po->id, 'branch_id' => $refs['source']->branch_id,
            'warehouse_id' => $refs['source']->id, 'received_at' => '2026-12-12', 'status' => 'posted',
            'created_by' => $refs['user']->id,
        ]);
        $grItem = GoodsReceiptItem::create([
            'goods_receipt_id' => $gr->id, 'purchase_order_item_id' => $poItem->id, 'product_id' => $refs['product']->id,
            'unit_id' => $unit->id, 'stock_dimension_id' => $dimensionId, 'qty_received' => '1.000000',
            'valuation_status' => 'resolved', 'valuation_resolved_qty' => '1.000000',
        ]);
        $invoice = PurchaseInvoice::create([
            'document_no' => 'TR-FIFO-INV', 'branch_id' => $refs['source']->branch_id, 'supplier_id' => $supplier->id,
            'supplier_invoice_no' => 'TR-FIFO-SUP-INV', 'invoice_date' => '2026-12-12', 'due_date' => '2027-01-12',
            'currency_id' => $currency->id, 'exchange_rate' => '1.00000000', 'status' => 'posted',
            'matching_status' => 'matched', 'subtotal' => '10.0000', 'tax_total' => '0.0000', 'grand_total' => '10.0000',
            'posted_at' => now(), 'created_by' => $refs['user']->id,
        ]);
        $invoiceItem = PurchaseInvoiceItem::create([
            'purchase_invoice_id' => $invoice->id, 'line_no' => 1, 'product_id' => $refs['product']->id,
            'unit_id' => $unit->id, 'qty' => '1.000000', 'unit_price' => '10.0000', 'line_total' => '10.0000',
        ]);
        $resolution = InventoryReceiptCostResolution::create([
            'goods_receipt_item_id' => $grItem->id, 'purchase_invoice_item_id' => $invoiceItem->id,
            'currency_id' => $currency->id, 'exchange_rate_snapshot' => '1.00000000', 'resolved_quantity' => '1.000000',
            'source_goods_amount' => '10.0000', 'base_goods_amount' => '10.0000', 'base_total_cost' => '10.0000',
            'allocation_basis' => 'matched_quantity', 'allocation_evidence' => ['test_fixture' => true],
            'resolver_version' => 1, 'resolved_by' => $refs['user']->id, 'resolved_at' => now(),
        ]);
        $receiptLedger = StockLedger::create([
            'event_id' => (string) \Illuminate\Support\Str::uuid(), 'transaction_uuid' => (string) \Illuminate\Support\Str::uuid(),
            'branch_id' => $refs['source']->branch_id, 'stock_dimension_id' => $dimensionId,
            'warehouse_id' => $refs['source']->id, 'product_id' => $refs['product']->id,
            'movement_type' => 'goods_receipt', 'quantity_delta' => '1.000000', 'qty_in' => '1.000000', 'qty_out' => '0.000000',
            'source_type' => 'goods_receipt', 'source_id' => $gr->id, 'source_line_id' => $grItem->id,
            'reason' => 'FIFO serial transfer receipt fixture', 'created_by' => $refs['user']->id,
            'occurred_at' => now(), 'transaction_date' => now(), 'posted_at' => now(),
        ]);
        $layer = InventoryCostLayer::create([
            'receipt_cost_resolution_id' => $resolution->id, 'goods_receipt_item_id' => $grItem->id,
            'stock_dimension_id' => $dimensionId, 'product_id' => $refs['product']->id,
            'branch_id' => $refs['source']->branch_id, 'warehouse_id' => $refs['source']->id,
            'layer_date' => '2026-12-12 10:00:00', 'received_quantity' => '1.000000',
            'remaining_quantity' => '1.000000', 'unit_cost_base' => '10.000000',
            'original_total_cost_base' => '10.0000', 'status' => 'open',
        ]);
        InventoryCostLayerMovement::create([
            'event_id' => (string) \Illuminate\Support\Str::uuid(), 'cost_layer_id' => $layer->id,
            'stock_ledger_id' => $receiptLedger->id, 'movement_type' => 'receipt',
            'quantity_in' => '1.000000', 'quantity_out' => '0.000000', 'unit_cost_base' => '10.000000',
            'total_cost_base' => '10.0000', 'source_type' => 'purchase_invoice', 'source_id' => $invoice->id,
            'source_line_id' => $invoiceItem->id, 'created_by' => $refs['user']->id, 'occurred_at' => now(),
        ]);

        return $layer;
    }

    public function test_serial_transfer_clears_source_dimension_during_transit_and_sets_destination_on_receipt(): void
    {
        $refs = $this->setupActor();
        $refs['product']->update(['tracking_type' => 'serial']);
        $serial = SerialNumber::query()->create([
            'product_id' => $refs['product']->id,
            'serial_no' => 'TR-SERIAL-001',
        ]);
        $sourceDimension = app(\App\Services\Inventory\StockDimensionService::class)->getOrCreate(
            $refs['source'],
            (int) $refs['product']->id,
            null,
            (int) $refs['user']->id,
            serialId: (int) $serial->id,
        );
        $serial->update(['current_stock_dimension_id' => $sourceDimension->id]);
        StockBalance::query()->create([
            'stock_dimension_id' => $sourceDimension->id,
            'warehouse_id' => $refs['source']->id,
            'product_id' => $refs['product']->id,
            'variant_id' => null,
            'variant_key' => 0,
            'on_hand' => '1.000000',
        ]);

        $this->actingAs($refs['user'], 'web')->withHeader('Idempotency-Key', 'transfer-serial-create-001')
            ->postJson('/api/v1/inventory/transfers', [
                'source_warehouse_id' => $refs['source']->id,
                'destination_warehouse_id' => $refs['destination']->id,
                'items' => [[
                    'product_id' => $refs['product']->id,
                    'serial_id' => $serial->id,
                    'quantity' => '1.000000',
                ]],
            ])->assertCreated();
        $transferId = (int) \App\Models\StockTransfer::query()->value('id');

        $this->withHeader('Idempotency-Key', 'transfer-serial-dispatch-001')
            ->postJson("/api/v1/inventory/transfers/{$transferId}/dispatch")
            ->assertOk();
        $this->assertDatabaseHas('serial_numbers', ['id' => $serial->id, 'current_stock_dimension_id' => null]);
        $this->getJson('/api/v1/inventory/serial-numbers?product_id='.$refs['product']->id.'&available_for_receipt=1')
            ->assertOk()->assertJsonCount(0, 'data');
        $this->assertDatabaseHas('stock_balances', [
            'stock_dimension_id' => $sourceDimension->id,
            'on_hand' => '0.000000',
            'qty_in_transit' => '1.000000',
        ]);

        $this->withHeader('Idempotency-Key', 'transfer-serial-receive-001')
            ->postJson("/api/v1/inventory/transfers/{$transferId}/receive")
            ->assertOk();
        $destinationDimensionId = (int) \App\Models\StockDimension::query()
            ->where('warehouse_id', $refs['destination']->id)
            ->where('serial_id', $serial->id)
            ->value('id');
        $this->assertGreaterThan(0, $destinationDimensionId);
        $this->assertDatabaseHas('serial_numbers', ['id' => $serial->id, 'current_stock_dimension_id' => $destinationDimensionId]);
        $this->assertDatabaseHas('stock_balances', [
            'stock_dimension_id' => $destinationDimensionId,
            'on_hand' => '1.000000',
            'qty_in_transit' => '0.000000',
        ]);
        $this->assertDatabaseCount('stock_ledger', 2);
    }

    public function test_fifo_serial_transfer_preserves_cost_layer_through_dispatch_and_receipt(): void
    {
        $refs = $this->setupActor();
        $refs['product']->update(['tracking_type' => 'serial', 'valuation_method' => 'fifo']);
        $serial = SerialNumber::query()->create(['product_id' => $refs['product']->id, 'serial_no' => 'TR-FIFO-SERIAL-001']);
        $sourceDimension = app(\App\Services\Inventory\StockDimensionService::class)->getOrCreate(
            $refs['source'], (int) $refs['product']->id, null, (int) $refs['user']->id, serialId: (int) $serial->id,
        );
        $serial->update(['current_stock_dimension_id' => $sourceDimension->id]);
        StockBalance::query()->create([
            'stock_dimension_id' => $sourceDimension->id, 'warehouse_id' => $refs['source']->id,
            'product_id' => $refs['product']->id, 'variant_id' => null, 'variant_key' => 0, 'on_hand' => '1.000000',
        ]);
        $sourceLayer = $this->createFifoSerialCostLayer($refs, (int) $sourceDimension->id);

        $created = $this->actingAs($refs['user'], 'web')->withHeader('Idempotency-Key', 'transfer-fifo-serial-create')
            ->postJson('/api/v1/inventory/transfers', [
                'source_warehouse_id' => $refs['source']->id,
                'destination_warehouse_id' => $refs['destination']->id,
                'items' => [[
                    'product_id' => $refs['product']->id,
                    'serial_id' => $serial->id,
                    'quantity' => '1.000000',
                ]],
            ])->assertCreated();
        $transferId = (int) $created->json('data.stock_transfer.id');
        $lineId = (int) \App\Models\StockTransferLine::query()->where('stock_transfer_id', $transferId)->value('id');

        $this->withHeader('Idempotency-Key', 'transfer-fifo-serial-dispatch')
            ->postJson("/api/v1/inventory/transfers/{$transferId}/dispatch")
            ->assertOk();
        $dispatchLedger = StockLedger::query()->where('source_type', 'stock_transfer')
            ->where('source_id', $transferId)->where('movement_type', 'transfer_dispatch')->firstOrFail();
        $this->assertSame('10.0000', $dispatchLedger->total_cost);
        $this->assertSame('10.000000', $dispatchLedger->unit_cost);
        $this->assertSame('0.000000', $sourceLayer->fresh()->remaining_quantity);
        $this->assertSame('depleted', $sourceLayer->fresh()->status);
        $this->assertDatabaseHas('inventory_cost_layer_movements', [
            'cost_layer_id' => $sourceLayer->id, 'stock_ledger_id' => $dispatchLedger->id,
            'movement_type' => 'transfer_out', 'quantity_out' => '1.000000', 'total_cost_base' => '10.0000',
        ]);
        $this->assertDatabaseHas('inventory_transfer_cost_allocations', [
            'stock_transfer_id' => $transferId, 'transfer_line_id' => $lineId,
            'source_cost_layer_id' => $sourceLayer->id, 'quantity' => '1.000000', 'status' => 'in_transit',
        ]);
        $this->assertDatabaseHas('serial_numbers', ['id' => $serial->id, 'current_stock_dimension_id' => null]);

        $this->withHeader('Idempotency-Key', 'transfer-fifo-serial-receive')
            ->postJson("/api/v1/inventory/transfers/{$transferId}/receive")
            ->assertOk();
        $destinationDimension = \App\Models\StockDimension::query()
            ->where('warehouse_id', $refs['destination']->id)->where('serial_id', $serial->id)->firstOrFail();
        $receiptLedger = StockLedger::query()->where('source_type', 'stock_transfer')
            ->where('source_id', $transferId)->where('movement_type', 'transfer_receipt')->firstOrFail();
        $destinationLayer = InventoryCostLayer::query()->where('source_cost_layer_id', $sourceLayer->id)->firstOrFail();

        $this->assertSame('10.0000', $receiptLedger->total_cost);
        $this->assertSame('10.000000', $receiptLedger->unit_cost);
        $this->assertSame((int) $destinationDimension->id, (int) $destinationLayer->stock_dimension_id);
        $this->assertSame('1.000000', $destinationLayer->received_quantity);
        $this->assertSame('1.000000', $destinationLayer->remaining_quantity);
        $this->assertSame('10.00000000', $destinationLayer->unit_cost_base);
        $this->assertSame('10.0000', $destinationLayer->original_total_cost_base);
        $this->assertDatabaseHas('inventory_cost_layer_movements', [
            'cost_layer_id' => $destinationLayer->id, 'stock_ledger_id' => $receiptLedger->id,
            'movement_type' => 'transfer_in', 'quantity_in' => '1.000000', 'total_cost_base' => '10.0000',
        ]);
        $this->assertDatabaseHas('inventory_transfer_cost_allocations', [
            'stock_transfer_id' => $transferId, 'transfer_line_id' => $lineId,
            'source_cost_layer_id' => $sourceLayer->id, 'destination_cost_layer_id' => $destinationLayer->id,
            'source_stock_ledger_id' => $dispatchLedger->id, 'destination_stock_ledger_id' => $receiptLedger->id,
            'status' => 'received',
        ]);
        $this->assertDatabaseHas('serial_numbers', ['id' => $serial->id, 'current_stock_dimension_id' => $destinationDimension->id]);
        $this->assertDatabaseHas('stock_balances', [
            'stock_dimension_id' => $destinationDimension->id, 'on_hand' => '1.000000', 'qty_in_transit' => '0.000000',
        ]);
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

    public function test_mwa_transfer_api_preserves_average_cost_between_warehouse_balances(): void
    {
        $refs = $this->setupActor();
        $refs['product']->update(['valuation_method' => 'mwa']);
        $this->createStockBalance($refs['source'], $refs['product'], $refs['user']->id, '12.000000');
        app(\App\Services\Inventory\MwaValuationService::class)->receive(
            (int) $refs['source']->id, (int) $refs['product']->id, '12.000000', '120.0000',
            (int) $refs['user']->id, 'test_opening', 201, null,
        );
        $this->actingAs($refs['user'], 'web')->withHeader('Idempotency-Key', 'mwa-transfer-create-001')
            ->postJson('/api/v1/inventory/transfers', [
                'source_warehouse_id' => $refs['source']->id, 'destination_warehouse_id' => $refs['destination']->id,
                'items' => [['product_id' => $refs['product']->id, 'quantity' => '5.000000']],
            ])->assertCreated();
        $transferId = (int) \App\Models\StockTransfer::query()->value('id');

        $this->withHeader('Idempotency-Key', 'mwa-transfer-dispatch-001')
            ->postJson("/api/v1/inventory/transfers/{$transferId}/dispatch")->assertOk();
        $sourceBalance = \App\Models\InventoryMwaBalance::query()->where('warehouse_id', $refs['source']->id)->where('product_id', $refs['product']->id)->firstOrFail();
        $this->assertSame('7.000000', $sourceBalance->quantity_on_hand);
        $this->assertSame('70.0000', $sourceBalance->inventory_value_base);
        $this->assertDatabaseHas('inventory_mwa_transfer_allocations', [
            'stock_transfer_id' => $transferId, 'quantity' => '5.000000',
            'unit_cost_base' => '10.00000000', 'total_cost_base' => '50.0000', 'status' => 'in_transit',
        ]);
        $this->assertDatabaseHas('stock_ledger', ['movement_type' => 'transfer_dispatch', 'unit_cost' => '10.000000', 'total_cost' => '50.0000']);

        $this->withHeader('Idempotency-Key', 'mwa-transfer-receive-001')
            ->postJson("/api/v1/inventory/transfers/{$transferId}/receive")->assertOk();
        $destinationBalance = \App\Models\InventoryMwaBalance::query()->where('warehouse_id', $refs['destination']->id)->where('product_id', $refs['product']->id)->firstOrFail();
        $this->assertSame('5.000000', $destinationBalance->quantity_on_hand);
        $this->assertSame('50.0000', $destinationBalance->inventory_value_base);
        $this->assertSame('10.00000000', $destinationBalance->average_unit_cost_base);
        $this->assertDatabaseHas('inventory_mwa_transfer_allocations', ['stock_transfer_id' => $transferId, 'status' => 'received']);
        $this->assertDatabaseHas('stock_ledger', ['movement_type' => 'transfer_receipt', 'unit_cost' => '10.000000', 'total_cost' => '50.0000']);
        $this->assertDatabaseCount('inventory_mwa_movements', 3);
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
