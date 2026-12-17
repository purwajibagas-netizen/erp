<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Currency;
use App\Models\CompanyProfile;
use App\Models\InventoryCostLayer;
use App\Models\InventoryReceiptCostResolution;
use App\Models\InventoryValuationAuditEvent;
use App\Models\StockLedger;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierGroup;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;

class PurchaseInvoiceApiTest extends TestCase
{
    use RefreshDatabase;

    private function fixtures(): array
    {
        $user = User::create(['name' => 'AP Clerk', 'email' => 'ap-clerk@example.test', 'password' => 'StrongPassword!123']);
        $role = Role::create(['code' => 'AP_CLERK', 'name' => 'AP Clerk']);
        foreach (['purchasing.invoices.view', 'purchasing.invoices.manage'] as $code) {
            $role->permissions()->attach(Permission::create(['code' => $code, 'name' => $code, 'module' => 'purchasing']));
        }
        $user->roles()->attach($role, ['assigned_at' => now()]);
        $branch = Branch::create(['code' => 'AP', 'name' => 'AP Branch']);
        $user->branchAccess()->attach($branch);
        $currency = Currency::create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 2]);
        $unit = Unit::create(['code' => 'PCS', 'name' => 'Pieces', 'unit_type' => 'quantity', 'decimal_places' => 0]);
        $category = ProductCategory::create(['code' => 'AP-GEN', 'name' => 'AP General']);
        $product = Product::create([
            'public_id' => (string) Str::uuid(), 'code' => 'AP-ITEM', 'name' => 'AP Item',
            'category_id' => $category->id, 'product_type' => 'stock', 'base_unit_id' => $unit->id,
            'tracking_type' => 'none', 'is_stock_item' => true, 'is_purchasable' => true, 'is_sellable' => true,
        ]);
        $group = SupplierGroup::create(['code' => 'AP-GROUP', 'name' => 'AP Group']);
        $supplier = Supplier::create(['code' => 'AP-SUP', 'name' => 'AP Supplier', 'supplier_group_id' => $group->id]);
        $order = PurchaseOrder::create([
            'document_no' => 'PO-AP-001', 'branch_id' => $branch->id, 'supplier_id' => $supplier->id,
            'order_date' => '2026-12-14', 'expected_date' => '2026-12-20', 'currency_id' => $currency->id,
            'exchange_rate' => '1.00000000', 'status' => 'partially_received', 'subtotal' => '100.0000',
            'tax_total' => '0.0000', 'grand_total' => '100.0000', 'created_by' => $user->id,
        ]);
        $poItem = PurchaseOrderItem::create([
            'purchase_order_id' => $order->id, 'line_no' => 1, 'product_id' => $product->id,
            'qty_ordered' => '10.000000', 'qty_received' => '5.000000', 'qty_invoiced' => '0.000000',
            'unit_id' => $unit->id, 'unit_price' => '10.0000', 'discount_rate' => '0.0000', 'line_total' => '100.0000',
        ]);
        $receipt = GoodsReceipt::create([
            'document_no' => 'GR-AP-001', 'purchase_order_id' => $order->id, 'branch_id' => $branch->id,
            'warehouse_id' => \App\Models\Warehouse::create(['branch_id' => $branch->id, 'code' => 'AP-WH', 'name' => 'AP Warehouse'])->id,
            'received_at' => '2026-12-14', 'status' => 'posted', 'created_by' => $user->id,
        ]);
        $receiptItem = GoodsReceiptItem::create([
            'goods_receipt_id' => $receipt->id, 'purchase_order_item_id' => $poItem->id,
            'product_id' => $product->id, 'unit_id' => $unit->id, 'qty_received' => '5.000000',
        ]);
        return compact('user', 'branch', 'currency', 'unit', 'product', 'supplier', 'order', 'poItem', 'receiptItem');
    }

    private function createInvoice(array $f, string $price = '10.0000', string $keySuffix = ''): PurchaseInvoice
    {
        $response = $this->actingAs($f['user'], 'web')->withHeader('Idempotency-Key', 'purchase-invoice-' . $price . ($keySuffix !== '' ? '-' . $keySuffix : ''))
            ->postJson('/api/v1/purchasing/purchase-invoices', [
                'branch_id' => $f['branch']->id, 'supplier_id' => $f['supplier']->id,
                'supplier_invoice_no' => 'SUP-INV-' . str_replace('.', '-', $price) . ($keySuffix !== '' ? '-' . $keySuffix : ''),
                'invoice_date' => '2026-12-14', 'due_date' => '2027-01-14',
                'currency_id' => $f['currency']->id,
                'items' => [['product_id' => $f['product']->id, 'unit_id' => $f['unit']->id, 'qty' => '5.000000', 'unit_price' => $price]],
            ])->assertCreated();
        return PurchaseInvoice::query()->with('items')->findOrFail($response->json('data.purchase_invoice.id'));
    }


    private function createPostedMatchedInvoiceForValuation(array $f): PurchaseInvoice
    {
        $warehouse = \App\Models\Warehouse::query()->findOrFail($f['receiptItem']->goodsReceipt->warehouse_id);
        $dimension = app(\App\Services\Inventory\StockDimensionService::class)->getOrCreate(
            $warehouse, (int) $f['product']->id, null, (int) $f['user']->id,
        );
        $f['receiptItem']->update(['stock_dimension_id' => $dimension->id]);
        CompanyProfile::query()->create(['legal_name' => 'ERP Test Company', 'base_currency_id' => $f['currency']->id]);

        $invoice = $this->createInvoice($f);
        $this->withHeader('Idempotency-Key', 'valuation-match-' . $invoice->id)
            ->postJson("/api/v1/purchasing/purchase-invoices/{$invoice->id}/match", [
                'allocations' => [[
                    'purchase_invoice_item_id' => $invoice->items->first()->id,
                    'purchase_order_item_id' => $f['poItem']->id,
                    'goods_receipt_item_id' => $f['receiptItem']->id,
                    'matched_qty' => '5.000000',
                ]],
            ])->assertOk()->assertJsonPath('data.purchase_invoice.matching_status', 'matched');

        $invoice->update(['status' => 'posted', 'matching_status' => 'matched', 'posted_at' => now()]);
        return $invoice->fresh(['items']);
    }

    public function test_one_invoice_line_can_match_receipts_across_two_purchase_orders(): void
    {
        $f = $this->fixtures();
        $f['receiptItem']->update(['qty_received' => '2.000000']);

        $secondOrder = PurchaseOrder::create([
            'document_no' => 'PO-AP-002', 'branch_id' => $f['branch']->id, 'supplier_id' => $f['supplier']->id,
            'order_date' => '2026-12-15', 'expected_date' => '2026-12-21', 'currency_id' => $f['currency']->id,
            'exchange_rate' => '1.00000000', 'status' => 'received', 'subtotal' => '30.0000',
            'tax_total' => '0.0000', 'grand_total' => '30.0000', 'created_by' => $f['user']->id,
        ]);
        $secondPoItem = PurchaseOrderItem::create([
            'purchase_order_id' => $secondOrder->id, 'line_no' => 1, 'product_id' => $f['product']->id,
            'qty_ordered' => '3.000000', 'qty_received' => '3.000000', 'qty_invoiced' => '0.000000',
            'unit_id' => $f['unit']->id, 'unit_price' => '10.0000', 'discount_rate' => '0.0000', 'line_total' => '30.0000',
        ]);
        $secondReceipt = GoodsReceipt::create([
            'document_no' => 'GR-AP-002', 'purchase_order_id' => $secondOrder->id, 'branch_id' => $f['branch']->id,
            'warehouse_id' => $f['receiptItem']->goodsReceipt->warehouse_id,
            'received_at' => '2026-12-15', 'status' => 'posted', 'created_by' => $f['user']->id,
        ]);
        $secondReceiptItem = GoodsReceiptItem::create([
            'goods_receipt_id' => $secondReceipt->id, 'purchase_order_item_id' => $secondPoItem->id,
            'product_id' => $f['product']->id, 'unit_id' => $f['unit']->id, 'qty_received' => '3.000000',
        ]);

        $invoice = $this->createInvoice($f);
        $this->withHeader('Idempotency-Key', 'purchase-invoice-match-cross-po')
            ->postJson("/api/v1/purchasing/purchase-invoices/{$invoice->id}/match", [
                'allocations' => [
                    [
                        'purchase_invoice_item_id' => $invoice->items->first()->id,
                        'purchase_order_item_id' => $f['poItem']->id,
                        'goods_receipt_item_id' => $f['receiptItem']->id,
                        'matched_qty' => '2.000000',
                    ],
                    [
                        'purchase_invoice_item_id' => $invoice->items->first()->id,
                        'purchase_order_item_id' => $secondPoItem->id,
                        'goods_receipt_item_id' => $secondReceiptItem->id,
                        'matched_qty' => '3.000000',
                    ],
                ],
            ])->assertOk()->assertJsonPath('data.purchase_invoice.matching_status', 'matched');

        $this->assertDatabaseHas('purchase_order_items', ['id' => $f['poItem']->id, 'qty_invoiced' => '2.000000']);
        $this->assertDatabaseHas('purchase_order_items', ['id' => $secondPoItem->id, 'qty_invoiced' => '3.000000']);
        $this->assertDatabaseCount('three_way_match_allocations', 2);
        $this->assertDatabaseCount('match_disputes', 0);
    }

    public function test_purchase_invoice_matches_po_and_goods_receipt_and_updates_invoiced_quantity(): void
    {
        $f = $this->fixtures();
        $f['receiptItem']->update(['qty_received' => '3.000000']);
        $secondReceiptHeader = GoodsReceipt::create([
            'document_no' => 'GR-AP-002', 'purchase_order_id' => $f['order']->id, 'branch_id' => $f['branch']->id,
            'warehouse_id' => \App\Models\Warehouse::query()->where('branch_id', $f['branch']->id)->value('id'),
            'received_at' => '2026-12-15', 'status' => 'posted', 'created_by' => $f['user']->id,
        ]);
        $secondReceipt = GoodsReceiptItem::create([
            'goods_receipt_id' => $secondReceiptHeader->id,
            'purchase_order_item_id' => $f['poItem']->id,
            'product_id' => $f['product']->id,
            'unit_id' => $f['unit']->id,
            'qty_received' => '2.000000',
        ]);
        $invoice = $this->createInvoice($f);
        $this->withHeader('Idempotency-Key', 'purchase-invoice-match-exact')
            ->postJson("/api/v1/purchasing/purchase-invoices/{$invoice->id}/match", [
                'allocations' => [
                    [
                        'purchase_invoice_item_id' => $invoice->items->first()->id,
                        'purchase_order_item_id' => $f['poItem']->id,
                        'goods_receipt_item_id' => $f['receiptItem']->id,
                        'matched_qty' => '3.000000',
                    ],
                    [
                        'purchase_invoice_item_id' => $invoice->items->first()->id,
                        'purchase_order_item_id' => $f['poItem']->id,
                        'goods_receipt_item_id' => $secondReceipt->id,
                        'matched_qty' => '2.000000',
                    ],
                ],
            ])->assertOk()->assertJsonPath('data.purchase_invoice.matching_status', 'matched');

        $this->assertDatabaseHas('purchase_order_items', ['id' => $f['poItem']->id, 'qty_invoiced' => '5.000000']);
        $this->assertDatabaseHas('three_way_match_allocations', [
            'purchase_invoice_item_id' => $invoice->items->first()->id,
            'purchase_order_item_id' => $f['poItem']->id,
            'goods_receipt_item_id' => $f['receiptItem']->id,
            'matched_qty' => '3.000000',
            'result_status' => 'matched',
        ]);
        $this->assertDatabaseCount('three_way_match_allocations', 2);
        $this->assertDatabaseCount('match_disputes', 0);
    }

    public function test_purchase_invoice_price_variance_creates_exception_instead_of_auto_approval(): void
    {
        $f = $this->fixtures();
        $invoice = $this->createInvoice($f, '11.0000');
        $this->withHeader('Idempotency-Key', 'purchase-invoice-match-variance')
            ->postJson("/api/v1/purchasing/purchase-invoices/{$invoice->id}/match", [
                'allocations' => [[
                    'purchase_invoice_item_id' => $invoice->items->first()->id,
                    'purchase_order_item_id' => $f['poItem']->id,
                    'goods_receipt_item_id' => $f['receiptItem']->id,
                    'matched_qty' => '5.000000',
                ]],
            ])->assertOk()->assertJsonPath('data.purchase_invoice.matching_status', 'exception');

        $this->assertDatabaseHas('match_disputes', [
            'purchase_invoice_id' => $invoice->id,
            'reason_code' => 'UNIT_PRICE_VARIANCE',
            'status' => 'open',
        ]);
    }

    public function test_purchase_invoice_price_below_po_price_is_also_exception_under_zero_tolerance(): void
    {
        $f = $this->fixtures();
        $invoice = $this->createInvoice($f, '9.0000');
        $this->withHeader('Idempotency-Key', 'purchase-invoice-match-below-variance')
            ->postJson("/api/v1/purchasing/purchase-invoices/{$invoice->id}/match", [
                'allocations' => [[
                    'purchase_invoice_item_id' => $invoice->items->first()->id,
                    'purchase_order_item_id' => $f['poItem']->id,
                    'goods_receipt_item_id' => $f['receiptItem']->id,
                    'matched_qty' => '5.000000',
                ]],
            ])->assertOk()->assertJsonPath('data.purchase_invoice.matching_status', 'exception');

        $this->assertDatabaseHas('match_disputes', [
            'purchase_invoice_id' => $invoice->id,
            'reason_code' => 'UNIT_PRICE_VARIANCE',
            'status' => 'open',
        ]);
        $this->assertDatabaseHas('three_way_match_allocations', [
            'purchase_invoice_item_id' => $invoice->items->first()->id,
            'variance_amount' => '-5.0000',
            'result_status' => 'exception',
        ]);
    }

    public function test_goods_receipt_quantity_cannot_be_allocated_to_two_purchase_invoices(): void
    {
        $f = $this->fixtures();
        $firstInvoice = $this->createInvoice($f);
        $this->withHeader('Idempotency-Key', 'purchase-invoice-match-first-gr')
            ->postJson("/api/v1/purchasing/purchase-invoices/{$firstInvoice->id}/match", [
                'allocations' => [[
                    'purchase_invoice_item_id' => $firstInvoice->items->first()->id,
                    'purchase_order_item_id' => $f['poItem']->id,
                    'goods_receipt_item_id' => $f['receiptItem']->id,
                    'matched_qty' => '5.000000',
                ]],
            ])->assertOk()->assertJsonPath('data.purchase_invoice.matching_status', 'matched');

        $secondInvoice = $this->createInvoice($f);
        $secondInvoice->update(['supplier_invoice_no' => 'SUP-INV-SECOND']);
        $this->withHeader('Idempotency-Key', 'purchase-invoice-match-second-gr')
            ->postJson("/api/v1/purchasing/purchase-invoices/{$secondInvoice->id}/match", [
                'allocations' => [[
                    'purchase_invoice_item_id' => $secondInvoice->items->first()->id,
                    'purchase_order_item_id' => $f['poItem']->id,
                    'goods_receipt_item_id' => $f['receiptItem']->id,
                    'matched_qty' => '5.000000',
                ]],
            ])->assertStatus(409);

        $this->assertDatabaseHas('purchase_order_items', ['id' => $f['poItem']->id, 'qty_invoiced' => '5.000000']);
        $this->assertDatabaseCount('three_way_match_allocations', 1);
        $this->assertDatabaseCount('match_disputes', 0);
    }
    public function test_posted_matched_invoice_resolves_fifo_receipt_cost_once_and_audits_each_request(): void
    {
        $f = $this->fixtures();
        $invoice = $this->createPostedMatchedInvoiceForValuation($f);
        $url = "/api/v1/purchasing/purchase-invoices/{$invoice->id}/resolve-receipt-costs";

        $this->withHeader('Idempotency-Key', 'resolve-costs-first-' . $invoice->id)
            ->postJson($url)->assertOk()->assertJsonPath('data.resolved_allocations', 1);
        $this->withHeader('Idempotency-Key', 'resolve-costs-retry-' . $invoice->id)
            ->postJson($url)->assertOk()->assertJsonPath('data.resolved_allocations', 1);

        $this->assertDatabaseCount('inventory_receipt_cost_resolutions', 1);
        $this->assertDatabaseCount('inventory_cost_layers', 1);
        $this->assertDatabaseCount('inventory_cost_layer_movements', 1);
        $this->assertDatabaseCount('inventory_valuation_audit_events', 2);
        $event = InventoryValuationAuditEvent::query()->firstOrFail();
        try {
            $event->update(['event_type' => 'tampered']);
            $this->fail('Valuation audit event should be immutable.');
        } catch (\LogicException) {
            $this->assertTrue(true);
        }
        $resolution = InventoryReceiptCostResolution::query()->firstOrFail();
        $this->assertSame('50.0000', $resolution->base_total_cost);
        $layer = InventoryCostLayer::query()->firstOrFail();
        $this->assertSame('10.00000000', $layer->unit_cost_base);
    }

    public function test_receipt_cost_resolution_endpoint_requires_invoice_manage_permission(): void
    {
        $f = $this->fixtures();
        $invoice = $this->createPostedMatchedInvoiceForValuation($f);
        $permission = Permission::query()->where('code', 'purchasing.invoices.manage')->firstOrFail();
        $f['user']->roles()->firstOrFail()->permissions()->detach($permission->id);

        $this->withHeader('Idempotency-Key', 'resolve-costs-denied-' . $invoice->id)
            ->postJson("/api/v1/purchasing/purchase-invoices/{$invoice->id}/resolve-receipt-costs")
            ->assertForbidden();
        $this->assertDatabaseCount('inventory_valuation_audit_events', 0);
        $this->assertDatabaseCount('inventory_receipt_cost_resolutions', 0);
    }

    public function test_receipt_cost_resolution_endpoint_enforces_invoice_branch_scope(): void
    {
        $f = $this->fixtures();
        $invoice = $this->createPostedMatchedInvoiceForValuation($f);
        $f['user']->branchAccess()->detach($f['branch']->id);

        $this->withHeader('Idempotency-Key', 'resolve-costs-branch-denied-' . $invoice->id)
            ->postJson("/api/v1/purchasing/purchase-invoices/{$invoice->id}/resolve-receipt-costs")
            ->assertForbidden();
        $this->assertDatabaseCount('inventory_valuation_audit_events', 0);
        $this->assertDatabaseCount('inventory_receipt_cost_resolutions', 0);
    }
    public function test_fifo_delivery_consumption_decrements_layer_and_persists_cost_evidence(): void
    {
        $f = $this->fixtures();
        $invoice = $this->createPostedMatchedInvoiceForValuation($f);
        $this->withHeader('Idempotency-Key', 'resolve-for-fifo-consumption-' . $invoice->id)
            ->postJson("/api/v1/purchasing/purchase-invoices/{$invoice->id}/resolve-receipt-costs")
            ->assertOk();
        $layer = InventoryCostLayer::query()->firstOrFail();
        $dimensionId = (int) $f['receiptItem']->fresh()->stock_dimension_id;
        $service = app(\App\Services\Inventory\FifoCostLayerConsumptionService::class);
        $plan = $service->planForDelivery($dimensionId, '3.000000');

        $ledger = StockLedger::query()->create([
            'event_id' => (string) \Illuminate\Support\Str::uuid(),
            'transaction_uuid' => (string) \Illuminate\Support\Str::uuid(),
            'branch_id' => $f['branch']->id,
            'stock_dimension_id' => $dimensionId,
            'warehouse_id' => $f['receiptItem']->goodsReceipt->warehouse_id,
            'product_id' => $f['product']->id,
            'variant_id' => null,
            'movement_type' => 'delivery_out',
            'quantity_delta' => '-3.000000',
            'qty_in' => '0.000000',
            'qty_out' => '3.000000',
            'unit_cost' => $plan['unit_cost'],
            'total_cost' => $plan['total_cost'],
            'source_type' => 'delivery_order',
            'source_id' => 9871,
            'source_line_id' => 9872,
            'source_reference' => 'DO-FIFO-TEST',
            'reason' => 'FIFO consumption feature test',
            'created_by' => $f['user']->id,
            'occurred_at' => now(),
            'transaction_date' => now(),
            'posted_at' => now(),
        ]);
        $service->recordDeliveryConsumption($plan, $ledger, (int) $f['user']->id, 9871, 9872);
        $service->recordDeliveryConsumption($plan, $ledger, (int) $f['user']->id, 9871, 9872); // idempotent replay
        $tamperedPlan = $plan;
        $tamperedPlan['allocations'][0]['quantity'] = '4.000000';
        $tamperedPlan['allocations'][0]['total_cost'] = '40.0000';
        try {
            $service->recordDeliveryConsumption($tamperedPlan, $ledger, (int) $f['user']->id, 9871, 9872);
            $this->fail('A replay with altered allocation evidence must be rejected.');
        } catch (\LogicException) {
            $this->assertTrue(true);
        }

        $this->assertSame('2.000000', $layer->fresh()->remaining_quantity);
        $this->assertSame('30.0000', $ledger->fresh()->total_cost);
        $this->assertDatabaseHas('inventory_cost_consumptions', [
            'stock_ledger_id' => $ledger->id,
            'cost_layer_id' => $layer->id,
            'consumed_quantity' => '3.000000',
            'total_cost_base' => '30.0000',
        ]);
        $this->assertDatabaseHas('inventory_cost_layer_movements', [
            'stock_ledger_id' => $ledger->id,
            'cost_layer_id' => $layer->id,
            'movement_type' => 'delivery_out',
            'quantity_out' => '3.000000',
        ]);
    }

    public function test_fifo_transfer_preserves_source_layer_cost_across_partial_layer_dispatch_and_receipt(): void
    {
        $f = $this->fixtures();
        $invoice = $this->createPostedMatchedInvoiceForValuation($f);
        app(\App\Services\Inventory\ReceiptCostResolver::class)->resolvePostedInvoice((int) $invoice->id, (int) $f['user']->id);
        $sourceLayer = InventoryCostLayer::query()->firstOrFail();
        $sourceWarehouse = \App\Models\Warehouse::query()->findOrFail($f['receiptItem']->goodsReceipt->warehouse_id);
        $destinationWarehouse = \App\Models\Warehouse::query()->create([
            'branch_id' => $f['branch']->id, 'code' => 'AP-WH-DEST', 'name' => 'AP Destination Warehouse',
        ]);
        $transfer = \App\Models\StockTransfer::query()->create([
            'document_no' => 'ST-VALUATION-001', 'source_warehouse_id' => $sourceWarehouse->id,
            'destination_warehouse_id' => $destinationWarehouse->id, 'status' => 'in_transit', 'created_by' => $f['user']->id,
        ]);
        $line = \App\Models\StockTransferLine::query()->create([
            'stock_transfer_id' => $transfer->id, 'product_id' => $f['product']->id, 'quantity' => '3.000000',
        ]);
        $service = app(\App\Services\Inventory\FifoTransferCostService::class);
        $dispatchPlan = $service->planDispatch((int) $sourceLayer->stock_dimension_id, '3.000000');
        $this->assertNotNull($dispatchPlan);
        $dispatchLedger = StockLedger::query()->create([
            'event_id' => (string) Str::uuid(), 'transaction_uuid' => (string) Str::uuid(),
            'branch_id' => $f['branch']->id, 'stock_dimension_id' => $sourceLayer->stock_dimension_id,
            'warehouse_id' => $sourceWarehouse->id, 'product_id' => $f['product']->id,
            'movement_type' => 'transfer_dispatch', 'quantity_delta' => '-3.000000',
            'qty_in' => '0.000000', 'qty_out' => '3.000000', 'unit_cost' => $dispatchPlan['unit_cost'],
            'total_cost' => $dispatchPlan['total_cost'], 'source_type' => 'stock_transfer',
            'source_id' => $transfer->id, 'source_line_id' => $line->id, 'reason' => 'FIFO transfer valuation test', 'created_by' => $f['user']->id,
            'occurred_at' => now(), 'transaction_date' => now(), 'posted_at' => now(),
        ]);
        $service->recordDispatch($dispatchPlan, $dispatchLedger, (int) $transfer->id, (int) $line->id, (int) $f['user']->id);
        $this->assertDatabaseHas('inventory_cost_layers', ['id' => $sourceLayer->id, 'remaining_quantity' => '2.000000']);
        $this->assertDatabaseHas('stock_ledger', ['id' => $dispatchLedger->id, 'total_cost' => '30.0000']);

        $destinationDimension = app(\App\Services\Inventory\StockDimensionService::class)->getOrCreate(
            $destinationWarehouse, (int) $f['product']->id, null, (int) $f['user']->id,
        );
        $receiptPlan = $service->receiptPlan((int) $transfer->id, (int) $line->id, '3.000000');
        $this->assertNotNull($receiptPlan);
        $receiptLedger = StockLedger::query()->create([
            'event_id' => (string) Str::uuid(), 'transaction_uuid' => (string) Str::uuid(),
            'branch_id' => $f['branch']->id, 'stock_dimension_id' => $destinationDimension->id,
            'warehouse_id' => $destinationWarehouse->id, 'product_id' => $f['product']->id,
            'movement_type' => 'transfer_receipt', 'quantity_delta' => '3.000000',
            'qty_in' => '3.000000', 'qty_out' => '0.000000', 'unit_cost' => $receiptPlan['unit_cost'],
            'total_cost' => $receiptPlan['total_cost'], 'source_type' => 'stock_transfer',
            'source_id' => $transfer->id, 'source_line_id' => $line->id, 'reason' => 'FIFO transfer valuation test', 'created_by' => $f['user']->id,
            'occurred_at' => now(), 'transaction_date' => now(), 'posted_at' => now(),
        ]);
        $service->recordReceipt($receiptPlan, $receiptLedger, (int) $destinationDimension->id,
            (int) $f['branch']->id, (int) $destinationWarehouse->id, (int) $transfer->id,
            (int) $line->id, (int) $f['user']->id);

        $destinationLayer = InventoryCostLayer::query()->where('stock_dimension_id', $destinationDimension->id)->firstOrFail();
        $this->assertSame((int) $sourceLayer->id, (int) $destinationLayer->source_cost_layer_id);
        $this->assertSame((int) $sourceLayer->receipt_cost_resolution_id, (int) $destinationLayer->receipt_cost_resolution_id);
        $this->assertSame('3.000000', $destinationLayer->remaining_quantity);
        $this->assertSame('10.00000000', $destinationLayer->unit_cost_base);
        $this->assertDatabaseHas('stock_ledger', ['id' => $receiptLedger->id, 'total_cost' => '30.0000']);
        $this->assertDatabaseHas('inventory_transfer_cost_allocations', [
            'transfer_line_id' => $line->id, 'source_cost_layer_id' => $sourceLayer->id,
            'destination_cost_layer_id' => $destinationLayer->id, 'status' => 'received', 'quantity' => '3.000000',
        ]);
        $this->assertDatabaseHas('inventory_cost_layer_movements', ['stock_ledger_id' => $dispatchLedger->id, 'movement_type' => 'transfer_out']);
        $this->assertDatabaseHas('inventory_cost_layer_movements', ['stock_ledger_id' => $receiptLedger->id, 'movement_type' => 'transfer_in']);
    }

    public function test_stock_transfer_controller_dispatches_and_receives_resolved_fifo_layers_with_cost_provenance(): void
    {
        $f = $this->fixtures();
        $invoice = $this->createPostedMatchedInvoiceForValuation($f);
        app(\App\Services\Inventory\ReceiptCostResolver::class)->resolvePostedInvoice((int) $invoice->id, (int) $f['user']->id);
        $sourceLayer = InventoryCostLayer::query()->firstOrFail();
        $sourceWarehouse = \App\Models\Warehouse::query()->findOrFail($f['receiptItem']->goodsReceipt->warehouse_id);
        $destinationWarehouse = \App\Models\Warehouse::query()->create([
            'branch_id' => $f['branch']->id, 'code' => 'AP-WH-CTRL-DEST', 'name' => 'AP Controller Destination',
        ]);
        foreach (['inventory.stock.view', 'inventory.transfers.view', 'inventory.transfers.manage'] as $code) {
            $permission = Permission::query()->firstOrCreate(['code' => $code], ['name' => $code, 'module' => 'inventory']);
            $f['user']->roles()->first()->permissions()->syncWithoutDetaching([$permission->id]);
        }
        $f['user']->warehouseAccess()->attach([$sourceWarehouse->id, $destinationWarehouse->id]);
        \App\Models\StockBalance::query()->create([
            'stock_dimension_id' => $sourceLayer->stock_dimension_id, 'warehouse_id' => $sourceWarehouse->id,
            'product_id' => $f['product']->id, 'variant_id' => null, 'variant_key' => 0, 'on_hand' => '5.000000',
        ]);

        $created = $this->actingAs($f['user'], 'web')->withHeader('Idempotency-Key', 'fifo-controller-transfer-create')
            ->postJson('/api/v1/inventory/transfers', [
                'source_warehouse_id' => $sourceWarehouse->id, 'destination_warehouse_id' => $destinationWarehouse->id,
                'items' => [['product_id' => $f['product']->id, 'quantity' => '3.000000']],
            ])->assertCreated();
        $transferId = (int) $created->json('data.stock_transfer.id');
        $lineId = (int) $created->json('data.stock_transfer.items.0.id');

        $this->withHeader('Idempotency-Key', 'fifo-controller-transfer-dispatch')
            ->postJson("/api/v1/inventory/transfers/{$transferId}/dispatch")->assertOk()
            ->assertJsonPath('data.stock_transfer.status', 'in_transit');
        $this->assertDatabaseHas('inventory_cost_layers', ['id' => $sourceLayer->id, 'remaining_quantity' => '2.000000']);
        $this->assertDatabaseHas('stock_ledger', [
            'movement_type' => 'transfer_dispatch', 'source_line_id' => $lineId,
            'unit_cost' => '10.000000', 'total_cost' => '30.0000',
        ]);
        $this->assertDatabaseHas('inventory_transfer_cost_allocations', [
            'transfer_line_id' => $lineId, 'source_cost_layer_id' => $sourceLayer->id,
            'status' => 'in_transit', 'quantity' => '3.000000',
        ]);
        $this->withHeader('Idempotency-Key', 'fifo-controller-transfer-dispatch')
            ->postJson("/api/v1/inventory/transfers/{$transferId}/dispatch")->assertOk();
        $this->assertDatabaseCount('inventory_transfer_cost_allocations', 1);
        $this->assertDatabaseCount('stock_ledger', 1);

        $this->withHeader('Idempotency-Key', 'fifo-controller-transfer-receive')
            ->postJson("/api/v1/inventory/transfers/{$transferId}/receive")->assertOk()
            ->assertJsonPath('data.stock_transfer.status', 'received');
        $destinationDimension = \App\Models\StockDimension::query()
            ->where('warehouse_id', $destinationWarehouse->id)->where('product_id', $f['product']->id)->firstOrFail();
        $destinationLayer = InventoryCostLayer::query()->where('stock_dimension_id', $destinationDimension->id)->firstOrFail();
        $this->assertSame((int) $sourceLayer->id, (int) $destinationLayer->source_cost_layer_id);
        $this->assertSame('3.000000', $destinationLayer->remaining_quantity);
        $this->assertSame('10.00000000', $destinationLayer->unit_cost_base);
        $this->assertDatabaseHas('stock_ledger', [
            'movement_type' => 'transfer_receipt', 'source_line_id' => $lineId,
            'unit_cost' => '10.000000', 'total_cost' => '30.0000',
        ]);
        $this->assertDatabaseHas('inventory_transfer_cost_allocations', [
            'transfer_line_id' => $lineId, 'source_cost_layer_id' => $sourceLayer->id,
            'destination_cost_layer_id' => $destinationLayer->id, 'status' => 'received',
        ]);
        $this->assertDatabaseHas('inventory_cost_layer_movements', ['movement_type' => 'transfer_out', 'source_line_id' => $lineId]);
        $this->assertDatabaseHas('inventory_cost_layer_movements', ['movement_type' => 'transfer_in', 'source_line_id' => $lineId]);
        $this->withHeader('Idempotency-Key', 'fifo-controller-transfer-receive')
            ->postJson("/api/v1/inventory/transfers/{$transferId}/receive")->assertOk();
        $this->assertDatabaseCount('inventory_transfer_cost_allocations', 1);
        $this->assertDatabaseCount('inventory_cost_layers', 2);
        $this->assertDatabaseCount('stock_ledger', 2);
        $this->assertDatabaseCount('inventory_cost_layer_movements', 3);
    }

    public function test_manual_stock_adjustment_in_creates_a_costed_fifo_layer_and_ledger_evidence(): void
    {
        $f = $this->fixtures();
        $warehouse = \App\Models\Warehouse::query()->findOrFail($f['receiptItem']->goodsReceipt->warehouse_id);
        $f['user']->warehouseAccess()->attach($warehouse->id);
        $permission = Permission::query()->firstOrCreate(['code' => 'inventory.stock.manage'], ['name' => 'inventory.stock.manage', 'module' => 'inventory']);
        $f['user']->roles()->first()->permissions()->syncWithoutDetaching([$permission->id]);

        $this->actingAs($f['user'], 'web')->withHeader('Idempotency-Key', 'fifo-manual-adjustment-in')
            ->postJson('/api/v1/inventory/adjustments', [
                'warehouse_id' => $warehouse->id, 'product_id' => $f['product']->id,
                'direction' => 'in', 'quantity' => '4.000000', 'unit_cost_base' => '12.50000000',
                'source_reference' => 'OPENING-BALANCE-DOC-001', 'reason' => 'Opening balance with cost evidence',
            ])->assertCreated()->assertJsonPath('data.stock_movement.unit_cost', '12.500000')
            ->assertJsonPath('data.stock_movement.total_cost', '50.0000');

        $ledger = StockLedger::query()->where('movement_type', 'adjustment_in')->firstOrFail();
        $layer = InventoryCostLayer::query()->whereNull('receipt_cost_resolution_id')->firstOrFail();
        $this->assertSame('4.000000', $layer->remaining_quantity);
        $this->assertSame('12.50000000', $layer->unit_cost_base);
        $this->assertDatabaseHas('inventory_cost_layer_movements', [
            'cost_layer_id' => $layer->id, 'stock_ledger_id' => $ledger->id,
            'movement_type' => 'adjustment_in', 'quantity_in' => '4.000000', 'total_cost_base' => '50.0000',
        ]);
    }

    public function test_manual_stock_adjustment_in_updates_mwa_balance_and_links_cost_evidence(): void
    {
        $f = $this->fixtures();
        $f['product']->update(['valuation_method' => 'mwa']);
        $warehouse = \App\Models\Warehouse::query()->findOrFail($f['receiptItem']->goodsReceipt->warehouse_id);
        $f['user']->warehouseAccess()->attach($warehouse->id);
        $permission = Permission::query()->firstOrCreate(['code' => 'inventory.stock.manage'], ['name' => 'inventory.stock.manage', 'module' => 'inventory']);
        $f['user']->roles()->first()->permissions()->syncWithoutDetaching([$permission->id]);

        $this->actingAs($f['user'], 'web')->withHeader('Idempotency-Key', 'mwa-manual-adjustment-in')
            ->postJson('/api/v1/inventory/adjustments', [
                'warehouse_id' => $warehouse->id, 'product_id' => $f['product']->id,
                'direction' => 'in', 'quantity' => '4.000000', 'unit_cost_base' => '12.50000000',
                'source_reference' => 'MWA-OPENING-DOC-001', 'reason' => 'MWA opening balance with cost evidence',
            ])->assertCreated()->assertJsonPath('data.stock_movement.unit_cost', '12.500000')
            ->assertJsonPath('data.stock_movement.total_cost', '50.0000');

        $ledger = StockLedger::query()->where('movement_type', 'adjustment_in')->firstOrFail();
        $balance = \App\Models\InventoryMwaBalance::query()->where('warehouse_id', $warehouse->id)->where('product_id', $f['product']->id)->firstOrFail();
        $this->assertSame('4.000000', $balance->quantity_on_hand);
        $this->assertSame('50.0000', $balance->inventory_value_base);
        $this->assertSame('12.50000000', $balance->average_unit_cost_base);
        $this->assertDatabaseHas('inventory_mwa_movements', [
            'stock_ledger_id' => $ledger->id, 'movement_type' => 'adjustment_in',
            'quantity_in' => '4.000000', 'total_cost_base' => '50.0000',
        ]);
    }

    public function test_manual_stock_adjustment_out_consumes_fifo_layers_and_posts_cost_to_ledger(): void
    {
        $f = $this->fixtures();
        $invoice = $this->createPostedMatchedInvoiceForValuation($f);
        app(\App\Services\Inventory\ReceiptCostResolver::class)->resolvePostedInvoice((int) $invoice->id, (int) $f['user']->id);
        $layer = InventoryCostLayer::query()->firstOrFail();
        $warehouse = \App\Models\Warehouse::query()->findOrFail($f['receiptItem']->goodsReceipt->warehouse_id);
        $f['user']->warehouseAccess()->attach($warehouse->id);
        $permission = Permission::query()->firstOrCreate(['code' => 'inventory.stock.manage'], ['name' => 'inventory.stock.manage', 'module' => 'inventory']);
        $f['user']->roles()->first()->permissions()->syncWithoutDetaching([$permission->id]);
        \App\Models\StockBalance::query()->create([
            'stock_dimension_id' => $layer->stock_dimension_id, 'warehouse_id' => $warehouse->id,
            'product_id' => $f['product']->id, 'variant_id' => null, 'variant_key' => 0, 'on_hand' => '5.000000',
        ]);

        $this->actingAs($f['user'], 'web')->withHeader('Idempotency-Key', 'fifo-manual-adjustment-out')
            ->postJson('/api/v1/inventory/adjustments', [
                'warehouse_id' => $warehouse->id, 'product_id' => $f['product']->id,
                'direction' => 'out', 'quantity' => '2.000000', 'reason' => 'FIFO adjustment issue test',
            ])->assertCreated();

        $ledger = StockLedger::query()->where('movement_type', 'adjustment_out')->firstOrFail();
        $this->assertSame('10.000000', $ledger->unit_cost);
        $this->assertSame('20.0000', $ledger->total_cost);
        $this->assertDatabaseHas('inventory_cost_layers', ['id' => $layer->id, 'remaining_quantity' => '3.000000']);
        $this->assertDatabaseHas('inventory_cost_consumptions', [
            'stock_ledger_id' => $ledger->id, 'cost_layer_id' => $layer->id,
            'consumed_quantity' => '2.000000', 'total_cost_base' => '20.0000',
        ]);
        $this->assertDatabaseHas('inventory_cost_layer_movements', [
            'stock_ledger_id' => $ledger->id, 'movement_type' => 'adjustment_out',
            'source_type' => 'manual_adjustment', 'source_id' => $ledger->id, 'quantity_out' => '2.000000',
        ]);
    }

    public function test_stock_opname_negative_variance_consumes_fifo_layers_and_posts_cost_to_ledger(): void
    {
        $f = $this->fixtures();
        $invoice = $this->createPostedMatchedInvoiceForValuation($f);
        app(\App\Services\Inventory\ReceiptCostResolver::class)->resolvePostedInvoice((int) $invoice->id, (int) $f['user']->id);
        $layer = InventoryCostLayer::query()->firstOrFail();
        $warehouse = \App\Models\Warehouse::query()->findOrFail($f['receiptItem']->goodsReceipt->warehouse_id);
        $f['user']->warehouseAccess()->attach($warehouse->id);
        foreach (['inventory.opname.view', 'inventory.opname.manage', 'inventory.opname.count', 'inventory.opname.approve', 'inventory.opname.post'] as $code) {
            $permission = Permission::query()->firstOrCreate(['code' => $code], ['name' => $code, 'module' => 'inventory']);
            $f['user']->roles()->first()->permissions()->syncWithoutDetaching([$permission->id]);
        }
        \App\Models\StockBalance::query()->create([
            'stock_dimension_id' => $layer->stock_dimension_id, 'warehouse_id' => $warehouse->id,
            'product_id' => $f['product']->id, 'variant_id' => null, 'variant_key' => 0, 'on_hand' => '5.000000',
        ]);

        $created = $this->actingAs($f['user'], 'web')->withHeader('Idempotency-Key', 'fifo-opname-create')
            ->postJson('/api/v1/inventory/opnames', [
                'warehouse_id' => $warehouse->id, 'stock_dimension_ids' => [$layer->stock_dimension_id],
                'count_date' => now()->toDateString(),
            ])->assertCreated();
        $opnameId = (int) $created->json('data.id');
        $itemId = (int) $created->json('data.items.0.id');
        $this->withHeader('Idempotency-Key', 'fifo-opname-count')
            ->postJson("/api/v1/inventory/opnames/{$opnameId}/items/{$itemId}/count", ['counted_qty' => '3.000000'])->assertOk();
        $this->withHeader('Idempotency-Key', 'fifo-opname-submit')
            ->postJson("/api/v1/inventory/opnames/{$opnameId}/submit")->assertOk();
        $this->withHeader('Idempotency-Key', 'fifo-opname-approve')
            ->postJson("/api/v1/inventory/opnames/{$opnameId}/approve")->assertOk();
        $this->withHeader('Idempotency-Key', 'fifo-opname-post')
            ->postJson("/api/v1/inventory/opnames/{$opnameId}/post")->assertOk();

        $ledger = StockLedger::query()->where('source_type', 'stock_opname')->firstOrFail();
        $this->assertSame('-2.000000', $ledger->quantity_delta);
        $this->assertSame('10.000000', $ledger->unit_cost);
        $this->assertSame('20.0000', $ledger->total_cost);
        $this->assertDatabaseHas('inventory_cost_layers', ['id' => $layer->id, 'remaining_quantity' => '3.000000']);
        $this->assertDatabaseHas('inventory_cost_consumptions', [
            'stock_ledger_id' => $ledger->id, 'cost_layer_id' => $layer->id,
            'consumed_quantity' => '2.000000', 'total_cost_base' => '20.0000',
        ]);
        $this->assertDatabaseHas('inventory_cost_layer_movements', [
            'stock_ledger_id' => $ledger->id, 'movement_type' => 'stock_opname_out',
            'source_type' => 'stock_opname', 'source_id' => $opnameId, 'source_line_id' => $itemId,
            'quantity_out' => '2.000000',
        ]);
    }

    public function test_valuation_reconciliation_reports_layer_value_and_pending_quantity(): void
    {
        $f = $this->fixtures();
        $invoice = $this->createPostedMatchedInvoiceForValuation($f);
        app(\App\Services\Inventory\ReceiptCostResolver::class)->resolvePostedInvoice((int) $invoice->id, (int) $f['user']->id);
        $layer = InventoryCostLayer::query()->firstOrFail();
        $warehouse = \App\Models\Warehouse::query()->findOrFail($f['receiptItem']->goodsReceipt->warehouse_id);
        \App\Models\StockBalance::query()->create(['stock_dimension_id'=>$layer->stock_dimension_id,'warehouse_id'=>$warehouse->id,'product_id'=>$f['product']->id,'variant_id'=>null,'variant_key'=>0,'on_hand'=>'5.000000']);
        $permission = Permission::query()->firstOrCreate(['code'=>'inventory.stock.view'], ['name'=>'inventory.stock.view','module'=>'inventory']);
        $f['user']->roles()->first()->permissions()->syncWithoutDetaching([$permission->id]);
        $response = $this->actingAs($f['user'],'web')->getJson('/api/v1/inventory/valuation-reconciliation')->assertOk();
        $response->assertJsonCount(1,'data');
        $row = $response->json('data.0');
        $this->assertEquals(5.0,$row['on_hand_quantity']);
        $this->assertEquals(5.0,$row['valued_quantity']);
        $this->assertEquals(0.0,$row['unvalued_or_overvalued_quantity_gap']);
        $this->assertEquals(0.0,$row['pending_receipt_quantity']);
        $this->assertEquals(50.0,$row['remaining_value_base']);
    }

    public function test_mwa_balance_uses_warehouse_product_average_and_records_immutable_outbound_cost(): void
    {
        $f = $this->fixtures();
        $warehouse = \App\Models\Warehouse::query()->findOrFail($f['receiptItem']->goodsReceipt->warehouse_id);
        $service = app(\App\Services\Inventory\MwaValuationService::class);

        $balance = $service->receive((int) $warehouse->id, (int) $f['product']->id, '5.000000', '50.0000', (int) $f['user']->id, 'purchase_invoice', 101, 1001);
        $balance = $service->receive((int) $warehouse->id, (int) $f['product']->id, '5.000000', '70.0000', (int) $f['user']->id, 'purchase_invoice', 102, 1002);
        $this->assertSame('10.000000', $balance->quantity_on_hand);
        $this->assertSame('120.0000', $balance->inventory_value_base);
        $this->assertSame('12.00000000', $balance->average_unit_cost_base);

        $dimension = app(\App\Services\Inventory\StockDimensionService::class)->getOrCreate($warehouse, (int) $f['product']->id, null, (int) $f['user']->id);
        $plan = $service->planOutbound((int) $warehouse->id, (int) $f['product']->id, '3.000000');
        $event = (string) Str::uuid();
        $ledger = StockLedger::query()->create([
            'event_id' => $event, 'transaction_uuid' => $event, 'branch_id' => $f['branch']->id,
            'stock_dimension_id' => $dimension->id, 'warehouse_id' => $warehouse->id, 'product_id' => $f['product']->id, 'movement_type' => 'mwa_test_out',
            'quantity_delta' => '-3.000000', 'qty_in' => '0.000000', 'qty_out' => '3.000000',
            'unit_cost' => $plan['unit_cost'], 'total_cost' => $plan['total_cost'], 'source_type' => 'test',
            'source_id' => 1, 'source_line_id' => 1, 'reason' => 'MWA service test', 'created_by' => $f['user']->id,
            'occurred_at' => now(), 'posted_at' => now(),
        ]);
        $service->recordOutbound($plan, $ledger, (int) $f['user']->id, 'test', 1, 1, 'mwa_test_out');
        $service->recordOutbound($plan, $ledger, (int) $f['user']->id, 'test', 1, 1, 'mwa_test_out');

        $balance->refresh();
        $this->assertSame('7.000000', $balance->quantity_on_hand);
        $this->assertSame('84.0000', $balance->inventory_value_base);
        $this->assertSame('12.00000000', $balance->average_unit_cost_base);
        $this->assertSame('12.000000', $ledger->fresh()->unit_cost);
        $this->assertSame('36.0000', $ledger->fresh()->total_cost);
        $this->assertDatabaseCount('inventory_mwa_movements', 3);
        $this->assertDatabaseHas('inventory_mwa_movements', [
            'stock_ledger_id' => $ledger->id, 'quantity_out' => '3.000000',
            'total_cost_base' => '36.0000', 'balance_quantity_after' => '7.000000',
        ]);
        $movement = \App\Models\InventoryMwaMovement::query()->where('stock_ledger_id', $ledger->id)->firstOrFail();
        $this->expectException(\LogicException::class);
        $movement->delete();
    }


    public function test_mwa_receipt_resolution_accepts_serial_tracked_goods_at_warehouse_product_scope(): void
    {
        $f = $this->fixtures();
        $f['product']->update(['valuation_method' => 'mwa']);
        $invoice = $this->createPostedMatchedInvoiceForValuation($f);
        $f['product']->update(['tracking_type' => 'serial']);
        $warehouse = \App\Models\Warehouse::query()->findOrFail($f['receiptItem']->goodsReceipt->warehouse_id);
        $serial = \App\Models\SerialNumber::query()->create(['product_id' => $f['product']->id, 'serial_no' => 'AP-MWA-SERIAL-001']);
        $dimension = app(\App\Services\Inventory\StockDimensionService::class)->getOrCreate($warehouse, (int) $f['product']->id, null, (int) $f['user']->id, serialId: (int) $serial->id);
        $f['receiptItem']->update(['serial_id' => $serial->id, 'stock_dimension_id' => $dimension->id, 'qty_received' => '5.000000']);

        $result = app(\App\Services\Inventory\ReceiptCostResolver::class)->resolvePostedInvoice((int) $invoice->id, (int) $f['user']->id);
        $this->assertSame(1, $result['resolved_allocations']);
        $this->assertSame([], $result['pending_allocations']);
        $this->assertDatabaseHas('inventory_mwa_balances', [
            'warehouse_id' => $warehouse->id, 'product_id' => $f['product']->id,
            'quantity_on_hand' => '5.000000', 'inventory_value_base' => '50.0000',
        ]);
        $this->assertDatabaseHas('inventory_mwa_movements', ['movement_type' => 'receipt', 'quantity_in' => '5.000000', 'total_cost_base' => '50.0000']);
    }

    public function test_mwa_receipt_resolution_updates_warehouse_product_balance_without_fifo_layer(): void
    {
        $f = $this->fixtures();
        $f['product']->update(['valuation_method' => 'mwa']);
        $invoice = $this->createPostedMatchedInvoiceForValuation($f);
        $result = app(\App\Services\Inventory\ReceiptCostResolver::class)->resolvePostedInvoice((int) $invoice->id, (int) $f['user']->id);

        $this->assertSame(1, $result['resolved_allocations']);
        $this->assertSame(0, InventoryCostLayer::query()->count());
        $balance = \App\Models\InventoryMwaBalance::query()->where('warehouse_id', $f['receiptItem']->goodsReceipt->warehouse_id)->where('product_id', $f['product']->id)->firstOrFail();
        $this->assertSame('5.000000', $balance->quantity_on_hand);
        $this->assertSame('50.0000', $balance->inventory_value_base);
        $this->assertSame('10.00000000', $balance->average_unit_cost_base);
        $this->assertDatabaseHas('inventory_mwa_movements', [
            'receipt_cost_resolution_id' => InventoryReceiptCostResolution::query()->value('id'),
            'movement_type' => 'receipt', 'quantity_in' => '5.000000', 'total_cost_base' => '50.0000',
        ]);
        $this->assertSame('resolved', $f['receiptItem']->fresh()->valuation_status);
    }


    public function test_mwa_manual_adjustment_out_posts_average_cost_and_reduces_warehouse_value(): void
    {
        $f = $this->fixtures();
        $f['product']->update(['valuation_method' => 'mwa']);
        $warehouse = \App\Models\Warehouse::query()->findOrFail($f['receiptItem']->goodsReceipt->warehouse_id);
        $dimension = app(\App\Services\Inventory\StockDimensionService::class)->getOrCreate($warehouse, (int) $f['product']->id, null, (int) $f['user']->id);
        $f['user']->warehouseAccess()->attach($warehouse->id);
        $permission = Permission::query()->firstOrCreate(['code' => 'inventory.stock.manage'], ['name' => 'inventory.stock.manage', 'module' => 'inventory']);
        $f['user']->roles()->first()->permissions()->syncWithoutDetaching([$permission->id]);
        \App\Models\StockBalance::query()->create([
            'stock_dimension_id' => $dimension->id, 'warehouse_id' => $warehouse->id,
            'product_id' => $f['product']->id, 'variant_id' => null, 'variant_key' => 0, 'on_hand' => '5.000000',
        ]);
        $service = app(\App\Services\Inventory\MwaValuationService::class);
        $service->receive((int) $warehouse->id, (int) $f['product']->id, '5.000000', '50.0000', (int) $f['user']->id, 'test_opening', 9, null);

        $this->actingAs($f['user'], 'web')->withHeader('Idempotency-Key', 'mwa-manual-adjustment-out')
            ->postJson('/api/v1/inventory/adjustments', [
                'warehouse_id' => $warehouse->id, 'product_id' => $f['product']->id,
                'direction' => 'out', 'quantity' => '2.000000', 'reason' => 'MWA adjustment issue test',
            ])->assertCreated();

        $ledger = StockLedger::query()->where('movement_type', 'adjustment_out')->firstOrFail();
        $balance = \App\Models\InventoryMwaBalance::query()->firstOrFail();
        $this->assertSame('10.000000', $ledger->unit_cost);
        $this->assertSame('20.0000', $ledger->total_cost);
        $this->assertSame('3.000000', $balance->quantity_on_hand);
        $this->assertSame('30.0000', $balance->inventory_value_base);
        $this->assertDatabaseHas('inventory_mwa_movements', ['stock_ledger_id' => $ledger->id, 'quantity_out' => '2.000000', 'total_cost_base' => '20.0000']);
    }


    public function test_mwa_transfer_moves_average_cost_between_warehouse_balances_without_revaluation(): void
    {
        $f = $this->fixtures();
        $source = \App\Models\Warehouse::query()->findOrFail($f['receiptItem']->goodsReceipt->warehouse_id);
        $destination = \App\Models\Warehouse::query()->create(['branch_id' => $f['branch']->id, 'code' => 'MWA-DEST', 'name' => 'MWA Destination']);
        $dimensionService = app(\App\Services\Inventory\StockDimensionService::class);
        $sourceDimension = $dimensionService->getOrCreate($source, (int) $f['product']->id, null, (int) $f['user']->id);
        $destinationDimension = $dimensionService->getOrCreate($destination, (int) $f['product']->id, null, (int) $f['user']->id);
        $transfer = \App\Models\StockTransfer::query()->create([
            'document_no' => 'ST-MWA-001', 'source_warehouse_id' => $source->id,
            'destination_warehouse_id' => $destination->id, 'status' => 'in_transit', 'created_by' => $f['user']->id,
        ]);
        $line = \App\Models\StockTransferLine::query()->create([
            'stock_transfer_id' => $transfer->id, 'line_no' => 1, 'product_id' => $f['product']->id,
            'quantity' => '3.000000',
        ]);
        $service = app(\App\Services\Inventory\MwaValuationService::class);
        $service->receive((int) $source->id, (int) $f['product']->id, '5.000000', '50.0000', (int) $f['user']->id, 'test_opening', 10, null);
        $plan = $service->planOutbound((int) $source->id, (int) $f['product']->id, '3.000000');
        $dispatchEvent = (string) Str::uuid();
        $dispatchLedger = StockLedger::query()->create([
            'event_id' => $dispatchEvent, 'transaction_uuid' => $dispatchEvent, 'branch_id' => $f['branch']->id,
            'stock_dimension_id' => $sourceDimension->id, 'warehouse_id' => $source->id, 'product_id' => $f['product']->id, 'movement_type' => 'transfer_dispatch',
            'quantity_delta' => '-3.000000', 'qty_in' => '0.000000', 'qty_out' => '3.000000',
            'unit_cost' => $plan['unit_cost'], 'total_cost' => $plan['total_cost'], 'source_type' => 'stock_transfer',
            'source_id' => $transfer->id, 'source_line_id' => $line->id, 'reason' => 'MWA transfer dispatch',
            'created_by' => $f['user']->id, 'occurred_at' => now(), 'posted_at' => now(),
        ]);
        $service->recordTransferDispatch($plan, $dispatchLedger, (int) $transfer->id, (int) $line->id, (int) $f['user']->id);
        $receiptPlan = $service->planTransferReceipt((int) $transfer->id, (int) $line->id, '3.000000');
        $receiptEvent = (string) Str::uuid();
        $receiptLedger = StockLedger::query()->create([
            'event_id' => $receiptEvent, 'transaction_uuid' => $receiptEvent, 'branch_id' => $f['branch']->id,
            'stock_dimension_id' => $destinationDimension->id, 'warehouse_id' => $destination->id, 'product_id' => $f['product']->id, 'movement_type' => 'transfer_receipt',
            'quantity_delta' => '3.000000', 'qty_in' => '3.000000', 'qty_out' => '0.000000',
            'unit_cost' => $receiptPlan['unit_cost'], 'total_cost' => $receiptPlan['total_cost'], 'source_type' => 'stock_transfer',
            'source_id' => $transfer->id, 'source_line_id' => $line->id, 'reason' => 'MWA transfer receipt',
            'created_by' => $f['user']->id, 'occurred_at' => now(), 'posted_at' => now(),
        ]);
        $service->recordTransferReceipt($receiptPlan, $receiptLedger, (int) $destination->id, (int) $f['product']->id, (int) $f['user']->id, (int) $transfer->id, (int) $line->id);

        $sourceBalance = \App\Models\InventoryMwaBalance::query()->where('warehouse_id', $source->id)->firstOrFail();
        $destinationBalance = \App\Models\InventoryMwaBalance::query()->where('warehouse_id', $destination->id)->firstOrFail();
        $this->assertSame('2.000000', $sourceBalance->quantity_on_hand);
        $this->assertSame('20.0000', $sourceBalance->inventory_value_base);
        $this->assertSame('3.000000', $destinationBalance->quantity_on_hand);
        $this->assertSame('30.0000', $destinationBalance->inventory_value_base);
        $this->assertDatabaseHas('inventory_mwa_transfer_allocations', [
            'transfer_line_id' => $line->id, 'status' => 'received', 'source_stock_ledger_id' => $dispatchLedger->id,
            'destination_stock_ledger_id' => $receiptLedger->id, 'total_cost_base' => '30.0000',
        ]);
    }


    public function test_valuation_reconciliation_exposes_mwa_warehouse_product_scope_balance(): void
    {
        $f = $this->fixtures();
        $f['product']->update(['valuation_method' => 'mwa']);
        $invoice = $this->createPostedMatchedInvoiceForValuation($f);
        app(\App\Services\Inventory\ReceiptCostResolver::class)->resolvePostedInvoice((int) $invoice->id, (int) $f['user']->id);
        $permission = Permission::query()->firstOrCreate(['code' => 'inventory.stock.view'], ['name' => 'inventory.stock.view', 'module' => 'inventory']);
        $f['user']->roles()->first()->permissions()->syncWithoutDetaching([$permission->id]);
        $response = $this->actingAs($f['user'], 'web')->getJson('/api/v1/inventory/valuation-reconciliation')->assertOk();
        $this->assertArrayNotHasKey('mwa_scope_quantity', $response->json('data.0'));
        $scope = $this->getJson('/api/v1/inventory/mwa-valuation-scopes')->assertOk()->json('data.0');
        $this->assertEquals(5, $scope['quantity_on_hand']);
        $this->assertEquals(50, $scope['inventory_value_base']);
        $this->assertEquals(10, $scope['average_unit_cost_base']);
    }

    public function test_fifo_serial_invoice_matching_requires_explicit_serials_and_creates_per_serial_layers_with_ledger_provenance(): void
    {
        $f = $this->fixtures();
        $f['product']->update(['tracking_type' => 'serial', 'valuation_method' => 'fifo']);
        CompanyProfile::query()->create(['legal_name' => 'ERP Test Company', 'base_currency_id' => $f['currency']->id]);
        $warehouse = \App\Models\Warehouse::query()->findOrFail($f['receiptItem']->goodsReceipt->warehouse_id);
        $serialIds = [];
        $ledgerIds = [];
        for ($index = 1; $index <= 5; $index++) {
            $serial = \App\Models\SerialNumber::query()->create([
                'product_id' => $f['product']->id, 'serial_no' => 'AP-FIFO-SERIAL-'.str_pad((string) $index, 3, '0', STR_PAD_LEFT),
            ]);
            $dimension = app(\App\Services\Inventory\StockDimensionService::class)->getOrCreate(
                $warehouse, (int) $f['product']->id, null, (int) $f['user']->id, serialId: (int) $serial->id,
            );
            \Illuminate\Support\Facades\DB::table('goods_receipt_item_serials')->insert([
                'goods_receipt_item_id' => $f['receiptItem']->id, 'serial_id' => $serial->id,
                'stock_dimension_id' => $dimension->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $serialIds[] = (int) $serial->id;
            $ledger = StockLedger::query()->create([
                'event_id' => (string) Str::uuid(), 'transaction_uuid' => (string) Str::uuid(),
                'branch_id' => $f['branch']->id, 'stock_dimension_id' => $dimension->id,
                'warehouse_id' => $warehouse->id, 'product_id' => $f['product']->id,
                'movement_type' => 'goods_receipt', 'quantity_delta' => '1.000000',
                'qty_in' => '1.000000', 'qty_out' => '0.000000', 'source_type' => 'goods_receipt',
                'source_id' => $f['receiptItem']->goods_receipt_id, 'source_line_id' => $f['receiptItem']->id,
                'reason' => 'FIFO serial valuation test', 'created_by' => $f['user']->id,
                'occurred_at' => now(), 'transaction_date' => now(), 'posted_at' => now(),
            ]);
            $ledgerIds[] = (int) $ledger->id;
        }

        $invoice = $this->createInvoice($f);
        $invoice->items()->firstOrFail()->update(['qty' => '2.000000', 'line_total' => '20.0000']);
        $matchUrl = "/api/v1/purchasing/purchase-invoices/{$invoice->id}/match";
        $allocation = [
            'purchase_invoice_item_id' => $invoice->items->first()->id,
            'purchase_order_item_id' => $f['poItem']->id,
            'goods_receipt_item_id' => $f['receiptItem']->id,
            'matched_qty' => '2.000000',
        ];
        $this->actingAs($f['user'], 'web')->withHeader('Idempotency-Key', 'fifo-serial-match-missing')
            ->postJson($matchUrl, ['allocations' => [$allocation]])->assertUnprocessable();

        $this->withHeader('Idempotency-Key', 'fifo-serial-match-explicit')
            ->postJson($matchUrl, ['allocations' => [[...$allocation, 'serial_ids' => array_slice($serialIds, 0, 2)]]])
            ->assertOk()->assertJsonPath('data.purchase_invoice.matching_status', 'matched');

        $invoice->update(['status' => 'posted', 'matching_status' => 'matched', 'posted_at' => now()]);
        $result = app(\App\Services\Inventory\ReceiptCostResolver::class)->resolvePostedInvoice((int) $invoice->id, (int) $f['user']->id);
        $this->assertSame(1, $result['resolved_allocations']);
        $this->assertSame(2, InventoryCostLayer::query()->count());
        $this->assertDatabaseCount('inventory_cost_layer_movements', 2);
        foreach (array_slice($ledgerIds, 0, 2) as $ledgerId) {
            $this->assertDatabaseHas('inventory_cost_layer_movements', [
                'stock_ledger_id' => $ledgerId, 'movement_type' => 'receipt',
                'quantity_in' => '1.000000', 'total_cost_base' => '10.0000',
            ]);
        }
        $this->assertDatabaseHas('goods_receipt_items', [
            'id' => $f['receiptItem']->id, 'valuation_resolved_qty' => '2.000000', 'valuation_status' => 'partial',
        ]);

        $secondInvoice = $this->createInvoice($f, '10.0000', 'serial-second');
        $secondInvoice->items()->firstOrFail()->update(['qty' => '3.000000', 'line_total' => '30.0000']);
        $secondMatchUrl = "/api/v1/purchasing/purchase-invoices/{$secondInvoice->id}/match";
        $secondAllocation = [
            'purchase_invoice_item_id' => $secondInvoice->items->first()->id,
            'purchase_order_item_id' => $f['poItem']->id,
            'goods_receipt_item_id' => $f['receiptItem']->id,
            'matched_qty' => '3.000000',
        ];
        $this->withHeader('Idempotency-Key', 'fifo-serial-match-reuse')
            ->postJson($secondMatchUrl, ['allocations' => [[...$secondAllocation, 'serial_ids' => [$serialIds[0], $serialIds[2], $serialIds[3]]]]])
            ->assertUnprocessable();
        $this->withHeader('Idempotency-Key', 'fifo-serial-match-remaining')
            ->postJson($secondMatchUrl, ['allocations' => [[...$secondAllocation, 'serial_ids' => array_slice($serialIds, 2, 3)]]])
            ->assertOk()->assertJsonPath('data.purchase_invoice.matching_status', 'matched');

        $secondInvoice->update(['status' => 'posted', 'matching_status' => 'matched', 'posted_at' => now()]);
        $secondResult = app(\App\Services\Inventory\ReceiptCostResolver::class)->resolvePostedInvoice((int) $secondInvoice->id, (int) $f['user']->id);
        $this->assertSame(1, $secondResult['resolved_allocations']);
        $this->assertSame(5, InventoryCostLayer::query()->count());
        $this->assertDatabaseHas('goods_receipt_items', [
            'id' => $f['receiptItem']->id, 'valuation_resolved_qty' => '5.000000', 'valuation_status' => 'resolved',
        ]);
    }

    public function test_approved_matched_invoice_posts_gl_journal_and_creates_ap_open_item_atomically(): void
    {
        $f = $this->fixtures();
        $f['user']->roles()->first()->permissions()->attach([
            Permission::firstOrCreate(['code' => 'accounting.journals.post'], ['name' => 'accounting.journals.post', 'module' => 'accounting'])->id,
            Permission::firstOrCreate(['code' => 'accounting.journals.view'], ['name' => 'accounting.journals.view', 'module' => 'accounting'])->id,
            ...collect([
                'accounting.payments.post', 'accounting.payments.reverse', 'accounting.ap.view',
                'accounting.bank-reconciliation.view', 'accounting.bank-reconciliation.import',
                'accounting.bank-reconciliation.match', 'accounting.bank-reconciliation.close',
            ])->map(fn (string $code) => Permission::firstOrCreate(
                ['code' => $code], ['name' => $code, 'module' => 'accounting'],
            )->id)->all(),
        ]);
        CompanyProfile::query()->create(['legal_name' => 'ERP Posting Test', 'base_currency_id' => $f['currency']->id]);
        $inventory = \App\Models\ChartOfAccount::query()->create([
            'account_code' => 'INV-POST-001', 'account_name' => 'Inventory Posting Test',
            'account_type' => 'ASSET', 'normal_balance' => 'DEBIT', 'is_active' => true,
        ]);
        $ap = \App\Models\ChartOfAccount::query()->create([
            'account_code' => 'AP-POST-001', 'account_name' => 'AP Control Posting Test',
            'account_type' => 'LIABILITY', 'normal_balance' => 'CREDIT', 'is_control_account' => true, 'is_active' => true,
        ]);
        \App\Models\ProductCategoryAccountMapping::query()->create([
            'category_id' => $f['product']->category_id, 'inventory_account_id' => $inventory->id,
            'effective_from' => '2026-01-01', 'status' => 'active',
            'created_by' => $f['user']->id, 'activated_by' => $f['user']->id, 'activated_at' => now(),
        ]);
        $bank = \App\Models\ChartOfAccount::query()->create([
            'account_code' => 'BANK-POST-001', 'account_name' => 'Bank Posting Test',
            'account_type' => 'ASSET', 'normal_balance' => 'DEBIT', 'cash_bank_type' => 'BANK', 'is_active' => true,
        ]);
        $mapping = \App\Models\AccountPostingMappingVersion::query()->create([
            'mapping_code' => 'PUR-INV-AP-TEST', 'mapping_name' => 'Purchase Invoice AP Control Test',
            'source_module' => 'purchasing', 'source_event_key' => 'purchasing.invoice.posted',
            'event_schema_version' => '1', 'effect_key' => 'purchase_invoice_inventory_tax_ap',
            'effective_from' => '2026-01-01', 'version' => 1, 'status' => 'active',
            'created_by' => $f['user']->id, 'activated_by' => $f['user']->id, 'activated_at' => now(),
        ]);
        \App\Models\AccountPostingMappingLeg::query()->create([
            'mapping_version_id' => $mapping->id, 'line_no' => 1, 'side' => 'CREDIT',
            'account_id' => $ap->id, 'description' => 'ap_control',
        ]);
        $year = \App\Models\FinancialYear::query()->create([
            'name' => 'FY-POST-2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'status' => 'open',
        ]);
        $nextYear = \App\Models\FinancialYear::query()->create([
            'name' => 'FY-POST-2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31', 'status' => 'open',
        ]);
        \App\Models\FinancialPeriod::query()->create([
            'financial_year_id' => $nextYear->id, 'period_code' => '2027-01',
            'start_date' => '2027-01-01', 'end_date' => '2027-01-31', 'status' => 'open',
        ]);
        \App\Models\DocumentSequence::query()->create([
            'document_type' => 'journal_entry', 'branch_id' => $f['branch']->id,
            'financial_year_id' => $nextYear->id, 'prefix' => 'JE27', 'period_format' => 'year',
            'reset_policy' => 'year', 'next_number' => 1, 'padding' => 5, 'is_active' => true,
        ]);
        \App\Models\FinancialPeriod::query()->create([
            'financial_year_id' => $year->id, 'period_code' => '2026-12',
            'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'status' => 'open',
        ]);
        \App\Models\DocumentSequence::query()->create([
            'document_type' => 'journal_entry', 'branch_id' => $f['branch']->id,
            'financial_year_id' => $year->id, 'prefix' => 'JE', 'period_format' => 'year',
            'reset_policy' => 'year', 'next_number' => 1, 'padding' => 5, 'is_active' => true,
        ]);

        $invoice = $this->createInvoice($f);
        $this->withHeader('Idempotency-Key', 'invoice-post-match-' . $invoice->id)
            ->postJson("/api/v1/purchasing/purchase-invoices/{$invoice->id}/match", [
                'allocations' => [[
                    'purchase_invoice_item_id' => $invoice->items->first()->id,
                    'purchase_order_item_id' => $f['poItem']->id,
                    'goods_receipt_item_id' => $f['receiptItem']->id,
                    'matched_qty' => '5.000000',
                ]],
            ])->assertOk()->assertJsonPath('data.purchase_invoice.matching_status', 'matched');
        $f['user']->roles()->firstOrFail()->permissions()->attach(
            Permission::firstOrCreate(
                ['code' => 'workflow.requests.submit'],
                ['name' => 'Submit approval requests', 'module' => 'workflow'],
            )->id,
        );
        $approverRole = Role::create(['code' => 'PURCHASE_INVOICE_APPROVER', 'name' => 'Purchase Invoice Approver']);
        $approverRole->permissions()->attach(Permission::firstOrCreate(
            ['code' => 'workflow.requests.decide'],
            ['name' => 'Decide approval requests', 'module' => 'workflow'],
        ));
        $approver = User::create([
            'name' => 'Purchase Invoice Approver',
            'email' => 'purchase.invoice.approver@example.test',
            'password' => 'StrongPassword!123',
        ]);
        $approver->roles()->attach($approverRole, ['assigned_at' => now()]);
        $approver->branchAccess()->attach($f['branch']);

        $workflowAdmin = User::create([
            'name' => 'Workflow Administrator',
            'email' => 'purchase.invoice.workflow.admin@example.test',
            'password' => 'StrongPassword!123',
        ]);
        $adminRole = Role::create(['code' => 'PURCHASE_INVOICE_WORKFLOW_ADMIN', 'name' => 'Purchase Invoice Workflow Admin']);
        $adminRole->permissions()->attach(Permission::firstOrCreate(
            ['code' => 'workflow.definitions.manage'],
            ['name' => 'Manage workflow definitions', 'module' => 'workflow'],
        ));
        $workflowAdmin->roles()->attach($adminRole, ['assigned_at' => now()]);

        $definition = \App\Models\WorkflowDefinition::query()->create([
            'code' => 'PURCHASE_INVOICE_APPROVAL',
            'name' => 'Purchase Invoice Approval',
            'document_type' => 'purchase_invoice',
            'is_active' => true,
        ]);
        $version = $definition->versions()->create([
            'version_no' => 1,
            'status' => 'draft',
            'prevent_self_approval' => true,
            'created_by' => $workflowAdmin->id,
            'published_by' => $workflowAdmin->id,
            'published_at' => now(),
        ]);
        $version->steps()->create([
            'step_no' => 1,
            'name' => 'Purchase Invoice Approver',
            'approval_mode' => 'serial',
            'approver_type' => 'role',
            'approver_role_id' => $approverRole->id,
            'branch_id' => $f['branch']->id,
            'is_required' => true,
        ]);
        $version->update([
            'status' => 'published',
            'published_by' => $workflowAdmin->id,
            'published_at' => now(),
        ]);

        $approval = $this->actingAs($f['user'], 'web')
            ->withHeader('Idempotency-Key', 'invoice-approval-submit-' . $invoice->id)
            ->postJson('/api/v1/workflow/approval-requests', [
                'document_type' => 'purchase_invoice',
                'document_id' => (string) $invoice->id,
                'branch_id' => $f['branch']->id,
                'amount' => $invoice->grand_total,
                'currency_id' => $invoice->currency_id,
            ])->assertCreated()
            ->assertJsonPath('data.approval_request.document_type', 'purchase_invoice');

        $approvalId = $approval->json('data.approval_request.id');
        $this->assertDatabaseHas('purchase_invoices', [
            'id' => $invoice->id,
            'status' => 'pending_approval',
            'journal_entry_id' => null,
        ]);

        $this->app['auth']->forgetGuards();
        $this->actingAs($approver, 'web')
            ->postJson("/api/v1/workflow/approval-requests/{$approvalId}/approve", [
                'comment' => 'Purchase invoice verified before AP posting.',
            ])->assertOk()
            ->assertJsonPath('data.approval_request.status', 'approved');

        $invoice->refresh();
        $this->assertSame('approved', $invoice->status);
        $this->assertNull($invoice->journal_entry_id);

        $this->app['auth']->forgetGuards();
        $this->actingAs($f['user'], 'web');

        $this->withHeader('Idempotency-Key', 'invoice-post-journal-' . $invoice->id)
            ->postJson("/api/v1/purchasing/purchase-invoices/{$invoice->id}/post-journal")
            ->assertCreated()->assertJsonPath('data.status', 'posted')
            ->assertJsonPath('data.source_type', 'purchase_invoice');

        $invoice->refresh();
        $this->assertSame('posted', $invoice->status);
        $this->assertNotNull($invoice->journal_entry_id);
        $this->assertDatabaseHas('ap_open_items', [
            'purchase_invoice_id' => $invoice->id, 'supplier_id' => $f['supplier']->id,
            'branch_id' => $f['branch']->id, 'ap_account_id' => $ap->id,
            'original_amount' => '50.0000', 'outstanding_amount' => '50.0000', 'status' => 'open',
        ]);
        $this->assertDatabaseHas('journal_lines', [
            'journal_entry_id' => $invoice->journal_entry_id, 'account_id' => $inventory->id,
            'base_debit' => '50.0000', 'base_credit' => '0.0000',
        ]);
        $this->assertDatabaseHas('journal_lines', [
            'journal_entry_id' => $invoice->journal_entry_id, 'account_id' => $ap->id,
            'base_debit' => '0.0000', 'base_credit' => '50.0000', 'supplier_id' => $f['supplier']->id,
        ]);
        $this->assertDatabaseHas('outbox_messages', [
            'event_type' => 'PurchaseInvoicePosted', 'aggregate_id' => (string) $invoice->id,
        ]);
        $this->withHeader('Idempotency-Key', 'invoice-post-journal-duplicate-' . $invoice->id)
            ->postJson("/api/v1/purchasing/purchase-invoices/{$invoice->id}/post-journal")->assertStatus(409);
        \App\Models\DocumentSequence::query()->create([
            'document_type' => 'supplier_payment', 'branch_id' => $f['branch']->id,
            'financial_year_id' => $year->id, 'prefix' => 'SP', 'period_format' => 'year',
            'reset_policy' => 'year', 'next_number' => 1, 'padding' => 5, 'is_active' => true,
        ]);
        $payment = $this->withHeader('Idempotency-Key', 'invoice-post-payment-' . $invoice->id)
            ->postJson('/api/v1/accounting/supplier-payments', [
                'supplier_id' => $f['supplier']->id, 'branch_id' => $f['branch']->id,
                'payment_date' => '2026-12-16', 'bank_account_id' => $bank->id,
                'amount' => '50.0000', 'payment_method' => 'bank_transfer',
                'allocations' => [[
                    'ap_open_item_id' => \App\Models\ApOpenItem::query()->where('purchase_invoice_id', $invoice->id)->value('id'),
                    'allocated_amount' => '50.0000',
                ]],
            ])->assertCreated()->assertJsonPath('data.status', 'posted')->assertJsonPath('data.amount', '50.0000');
        $this->getJson('/api/v1/accounting/ap/reconciliation')->assertOk()
            ->assertJsonPath('data.is_reconciled', true)
            ->assertJsonPath('data.rows.0.subledger_balance', fn ($value) => (float) $value === 0.0)
            ->assertJsonPath('data.rows.0.ledger_balance', fn ($value) => (float) $value === 0.0);

        $bankJournalLineId = \App\Models\JournalLine::query()
            ->where('journal_entry_id', $payment->json('data.journal_entry_id'))
            ->where('account_id', $bank->id)->value('id');
        $this->assertNotNull($bankJournalLineId);
        $csv = UploadedFile::fake()->createWithContent(
            'purchase-invoice-payment.csv',
            "transaction_date,description,reference,amount,running_balance\n2026-12-16,Purchase invoice payment,BANK-PINV-001,-50.0000,-50.0000\n"
        );
        $batch = $this->withHeader('Idempotency-Key', 'invoice-payment-bank-import-' . $invoice->id)
            ->post('/api/v1/accounting/bank-reconciliation/imports', [
                'bank_account_id' => $bank->id, 'branch_id' => $f['branch']->id,
                'statement_start_date' => '2026-12-01', 'statement_end_date' => '2026-12-31', 'file' => $csv,
            ])->assertCreated()->json('data.id');
        $statementLineId = (int) \DB::table('bank_statement_lines')
            ->where('bank_statement_import_id', $batch)->value('id');
        $this->getJson("/api/v1/accounting/bank-reconciliation/lines/{$statementLineId}/candidates")
            ->assertOk()->assertJsonFragment(['id' => $bankJournalLineId]);
        $this->withHeader('Idempotency-Key', 'invoice-payment-bank-match-' . $invoice->id)
            ->postJson("/api/v1/accounting/bank-reconciliation/lines/{$statementLineId}/match", [
                'journal_line_id' => $bankJournalLineId,
            ])->assertOk()->assertJsonPath('data.matched_journal_line_id', $bankJournalLineId);
        $this->withHeader('Idempotency-Key', 'invoice-payment-bank-close-' . $invoice->id)
            ->postJson("/api/v1/accounting/bank-reconciliation/imports/{$batch}/close", [])
            ->assertOk()->assertJsonPath('data.status', 'closed');
        $this->assertDatabaseHas('bank_statement_imports', ['id' => $batch, 'status' => 'closed']);
        $this->assertDatabaseHas('bank_reconciliation_audit_events', [
            'bank_statement_import_id' => $batch, 'event_type' => 'matched',
        ]);
        $closedSnapshot = \DB::table('bank_statement_imports')->where('id', $batch)->value('closing_snapshot');
        $originalMatch = \DB::table('bank_statement_lines')->where('id', $statementLineId)->value('matched_journal_line_id');

        $reversal = $this->withHeader('Idempotency-Key', 'invoice-payment-reversal-' . $invoice->id)
            ->postJson("/api/v1/accounting/supplier-payments/{$payment->json('data.id')}/reverse", [
                'reversal_date' => '2027-01-05',
                'reason' => 'Reverse payment after bank statement period was closed.',
            ])->assertCreated();
        $reversalId = $reversal->json('data.id');
        $reversalJournal = \App\Models\JournalEntry::query()
            ->where('source_type', 'supplier_payment_reversal')
            ->where('source_id', $reversalId)
            ->firstOrFail();
        $reversalBankLine = \App\Models\JournalLine::query()
            ->where('journal_entry_id', $reversalJournal->id)
            ->where('account_id', $bank->id)
            ->firstOrFail();

        $this->assertSame('posted', $reversalJournal->status);
        $this->assertSame('2027-01-05', $reversalJournal->journal_date->toDateString());
        $this->assertSame('50.0000', $reversalBankLine->base_debit);
        $this->assertSame('0.0000', $reversalBankLine->base_credit);
        $this->assertDatabaseHas('ap_open_items', [
            'purchase_invoice_id' => $invoice->id, 'outstanding_amount' => '50.0000', 'status' => 'open',
        ]);
        $this->getJson('/api/v1/accounting/ap/reconciliation')->assertOk()
            ->assertJsonPath('data.is_reconciled', true)
            ->assertJsonPath('data.rows.0.subledger_balance', fn ($value) => (float) $value === 50.0)
            ->assertJsonPath('data.rows.0.ledger_balance', fn ($value) => (float) $value === 50.0);

        $this->assertSame($originalMatch, \DB::table('bank_statement_lines')->where('id', $statementLineId)->value('matched_journal_line_id'));
        $this->assertSame($closedSnapshot, \DB::table('bank_statement_imports')->where('id', $batch)->value('closing_snapshot'));
        $this->assertDatabaseHas('bank_statement_imports', ['id' => $batch, 'status' => 'closed']);

        $januaryCsv = UploadedFile::fake()->createWithContent(
            'purchase-payment-reversal-january.csv',
            "transaction_date,description,reference,amount,running_balance\n2027-01-05,Payment reversal,BANK-PINV-REV-001,50.0000,0.0000\n"
        );
        $januaryBatch = $this->withHeader('Idempotency-Key', 'invoice-payment-reversal-bank-import-' . $invoice->id)
            ->post('/api/v1/accounting/bank-reconciliation/imports', [
                'bank_account_id' => $bank->id, 'branch_id' => $f['branch']->id,
                'statement_start_date' => '2027-01-01', 'statement_end_date' => '2027-01-31', 'file' => $januaryCsv,
            ])->assertCreated()->json('data.id');
        $januaryStatementLineId = (int) \DB::table('bank_statement_lines')
            ->where('bank_statement_import_id', $januaryBatch)->value('id');
        $this->getJson("/api/v1/accounting/bank-reconciliation/lines/{$januaryStatementLineId}/candidates")
            ->assertOk()->assertJsonFragment(['id' => $reversalBankLine->id]);
        $this->withHeader('Idempotency-Key', 'invoice-payment-reversal-bank-match-' . $invoice->id)
            ->postJson("/api/v1/accounting/bank-reconciliation/lines/{$januaryStatementLineId}/match", [
                'journal_line_id' => $reversalBankLine->id,
            ])->assertOk()->assertJsonPath('data.matched_journal_line_id', $reversalBankLine->id);
        $this->withHeader('Idempotency-Key', 'invoice-payment-reversal-bank-close-' . $invoice->id)
            ->postJson("/api/v1/accounting/bank-reconciliation/imports/{$januaryBatch}/close", [])
            ->assertOk()->assertJsonPath('data.status', 'closed');
        $this->assertDatabaseHas('bank_reconciliation_audit_events', [
            'bank_statement_import_id' => $januaryBatch, 'event_type' => 'matched',
        ]);

    }
}
