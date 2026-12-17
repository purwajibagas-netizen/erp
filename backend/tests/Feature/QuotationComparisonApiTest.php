<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Currency;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestItem;
use App\Models\Rfq;
use App\Models\RfqItem;
use App\Models\RfqSupplier;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierGroup;
use App\Models\SupplierQuotation;
use App\Models\SupplierQuotationItem;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class QuotationComparisonApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_comparison_snapshots_submitted_offers_and_award_is_per_item_and_immutable(): void
    {
        $user = User::create(['name' => 'Buyer', 'email' => 'buyer-comparison@example.test', 'password' => 'StrongPassword!123']);
        $role = Role::create(['code' => 'COMPARISON_BUYER', 'name' => 'Comparison Buyer']);
        foreach (['purchasing.comparisons.view', 'purchasing.comparisons.manage'] as $code) {
            $role->permissions()->attach(Permission::create(['code' => $code, 'name' => $code, 'module' => 'purchasing']));
        }
        $user->roles()->attach($role, ['assigned_at' => now()]);

        $branch = Branch::create(['code' => 'QC-BR', 'name' => 'Comparison Branch']);
        $warehouse = Warehouse::create(['branch_id' => $branch->id, 'code' => 'QC-WH', 'name' => 'Comparison Warehouse']);
        $user->branchAccess()->attach($branch);
        $idr = Currency::create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 2, 'is_active' => true]);
        $usd = Currency::create(['code' => 'USD', 'name' => 'US Dollar', 'decimal_places' => 2, 'is_active' => true]);
        $unit = Unit::create(['code' => 'QC-PCS', 'name' => 'Pieces', 'unit_type' => 'quantity', 'decimal_places' => 0]);
        $category = ProductCategory::create(['code' => 'QC-CAT', 'name' => 'Comparison Category']);
        $product = Product::create([
            'public_id' => (string) Str::uuid(), 'code' => 'QC-ITEM', 'name' => 'Comparison Item',
            'category_id' => $category->id, 'product_type' => 'stock', 'base_unit_id' => $unit->id,
            'tracking_type' => 'none', 'is_stock_item' => true, 'is_purchasable' => true, 'is_sellable' => true,
        ]);
        $pr = PurchaseRequest::create([
            'document_no' => 'PR-QC-001', 'branch_id' => $branch->id, 'warehouse_id' => $warehouse->id,
            'requested_by' => $user->id, 'request_date' => today(), 'required_date' => today()->addDays(10),
            'currency_id' => $idr->id, 'estimated_total' => '1000.0000', 'status' => 'approved',
            'justification' => 'Comparison test',
        ]);
        $prItem = PurchaseRequestItem::create([
            'purchase_request_id' => $pr->id, 'line_no' => 1, 'product_id' => $product->id,
            'qty' => '2.000000', 'unit_id' => $unit->id, 'estimated_price' => '500.0000',
        ]);
        $rfq = Rfq::create([
            'document_no' => 'RFQ-QC-001', 'branch_id' => $branch->id, 'purchase_request_id' => $pr->id,
            'rfq_date' => today()->subDays(2), 'closing_date' => today()->addDay(),
            'status' => 'closed', 'created_by' => $user->id,
        ]);
        $rfqItem = RfqItem::create([
            'rfq_id' => $rfq->id, 'purchase_request_item_id' => $prItem->id, 'line_no' => 1,
            'product_id' => $product->id, 'qty' => '2.000000', 'unit_id' => $unit->id,
        ]);

        $group = SupplierGroup::create(['code' => 'QC-GROUP', 'name' => 'Comparison Suppliers']);
        $supplierA = Supplier::create(['code' => 'QC-A', 'name' => 'Supplier A', 'supplier_group_id' => $group->id]);
        $supplierB = Supplier::create(['code' => 'QC-B', 'name' => 'Supplier B', 'supplier_group_id' => $group->id]);

        $quoteItems = [];
        foreach ([[$supplierA, $idr, '100.0000', '200.0000', '1.00000000'], [$supplierB, $usd, '0.0100', '0.0200', '15000.00000000']] as $index => [$supplier, $currency, $unitPrice, $lineTotal, $rate]) {
            $rfqSupplier = RfqSupplier::create([
                'rfq_id' => $rfq->id, 'supplier_id' => $supplier->id, 'invitation_status' => 'responded',
            ]);
            $quotation = SupplierQuotation::create([
                'document_no' => 'SQ-QC-00'.($index + 1), 'rfq_id' => $rfq->id, 'rfq_supplier_id' => $rfqSupplier->id,
                'supplier_id' => $supplier->id, 'currency_id' => $currency->id, 'exchange_rate' => $rate,
                'quotation_date' => today(), 'status' => 'submitted', 'subtotal' => $lineTotal,
                'base_subtotal' => '200.0000', 'recorded_by' => $user->id, 'submitted_at' => now(),
            ]);
            $quoteItems[] = SupplierQuotationItem::create([
                'supplier_quotation_id' => $quotation->id, 'rfq_item_id' => $rfqItem->id, 'line_no' => 1,
                'qty' => '2.000000', 'unit_price' => $unitPrice, 'line_total' => $lineTotal,
                'base_unit_price' => '100.0000', 'base_line_total' => '200.0000',
            ]);
        }

        $response = $this->actingAs($user, 'web')
            ->withHeader('Idempotency-Key', 'quotation-comparison-create-001')
            ->postJson('/api/v1/purchasing/quotation-comparisons', ['rfq_id' => $rfq->id])
            ->assertCreated()
            ->assertJsonPath('data.comparison.status', 'draft')
            ->assertJsonPath('data.comparison.lines.0.offers.1.currency_code', 'USD');

        $comparisonId = (int) $response->json('data.comparison.id');
        $this->withHeader('Idempotency-Key', 'quotation-comparison-create-duplicate')
            ->postJson('/api/v1/purchasing/quotation-comparisons', ['rfq_id' => $rfq->id])
            ->assertStatus(409);

        $this->withHeader('Idempotency-Key', 'quotation-comparison-award-incomplete')
            ->postJson('/api/v1/purchasing/quotation-comparisons/'.$comparisonId.'/award', ['awards' => []])
            ->assertStatus(422);

        $this->assertDatabaseCount('quotation_comparison_offers', 2);
        $this->assertDatabaseHas('quotation_comparison_offers', [
            'supplier_quotation_item_id' => $quoteItems[1]->id,
            'currency_code' => 'USD',
            'exchange_rate' => '15000.00000000',
            'base_line_total' => '200.0000',
        ]);

        $this->withHeader('Idempotency-Key', 'quotation-comparison-award-001')
            ->postJson("/api/v1/purchasing/quotation-comparisons/{$comparisonId}/award", [
                'awards' => [[
                    'rfq_item_id' => $rfqItem->id,
                    'supplier_quotation_item_id' => $quoteItems[1]->id,
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.comparison.status', 'awarded')
            ->assertJsonPath('data.comparison.lines.0.awarded_quotation_item_id', $quoteItems[1]->id);

        $this->assertDatabaseHas('quotation_comparison_lines', [
            'quotation_comparison_id' => $comparisonId,
            'rfq_item_id' => $rfqItem->id,
            'awarded_quotation_item_id' => $quoteItems[1]->id,
        ]);

        $product->update(['is_active' => false]);
        $this->withHeader('Idempotency-Key', 'quotation-comparison-po-inactive-product')
            ->postJson("/api/v1/purchasing/quotation-comparisons/{$comparisonId}/create-purchase-orders")
            ->assertStatus(422);
        $this->assertDatabaseCount('purchase_orders', 0);
        $product->update(['is_active' => true]);

        $generated = $this->withHeader('Idempotency-Key', 'quotation-comparison-po-create-001')
            ->postJson("/api/v1/purchasing/quotation-comparisons/{$comparisonId}/create-purchase-orders")
            ->assertCreated()
            ->assertJsonCount(1, 'data.purchase_orders')
            ->assertJsonPath('data.purchase_orders.0.status', 'draft')
            ->assertJsonPath('data.purchase_orders.0.supplier_id', $supplierB->id)
            ->assertJsonPath('data.purchase_orders.0.warehouse_id', $warehouse->id)
            ->assertJsonPath('data.purchase_orders.0.currency_id', $usd->id)
            ->assertJsonPath('data.purchase_orders.0.exchange_rate', '15000.00000000');

        $purchaseOrderId = (int) $generated->json('data.purchase_orders.0.id');
        $this->assertDatabaseHas('purchase_orders', [
            'id' => $purchaseOrderId,
            'branch_id' => $branch->id,
            'warehouse_id' => $warehouse->id,
            'supplier_id' => $supplierB->id,
            'currency_id' => $usd->id,
            'exchange_rate' => '15000.00000000',
            'status' => 'draft',
            'subtotal' => '0.0200',
            'grand_total' => '0.0200',
        ]);
        $this->assertDatabaseHas('purchase_order_items', [
            'purchase_order_id' => $purchaseOrderId,
            'product_id' => $product->id,
            'qty_ordered' => '2.000000',
            'unit_id' => $unit->id,
            'unit_price' => '0.0100',
            'line_total' => '0.0200',
        ]);
        $this->assertDatabaseHas('quotation_comparison_purchase_orders', [
            'quotation_comparison_id' => $comparisonId,
            'supplier_id' => $supplierB->id,
            'purchase_order_id' => $purchaseOrderId,
        ]);

        $this->withHeader('Idempotency-Key', 'quotation-comparison-po-create-duplicate')
            ->postJson("/api/v1/purchasing/quotation-comparisons/{$comparisonId}/create-purchase-orders")
            ->assertStatus(409);
        $this->assertDatabaseCount('purchase_orders', 1);

        $this->withHeader('Idempotency-Key', 'quotation-comparison-award-002')
            ->postJson("/api/v1/purchasing/quotation-comparisons/{$comparisonId}/award", [
                'awards' => [[
                    'rfq_item_id' => $rfqItem->id,
                    'supplier_quotation_item_id' => $quoteItems[0]->id,
                ]],
            ])
            ->assertStatus(409);
    }
}
