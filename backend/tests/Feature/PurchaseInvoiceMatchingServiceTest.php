<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Currency;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseInvoiceItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\SupplierGroup;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Purchasing\PurchaseInvoiceMatchingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;
use Tests\TestCase;

class PurchaseInvoiceMatchingServiceTest extends TestCase
{
    use RefreshDatabase;

    private function matchingScenario(array $overrides = []): array
    {
        $branch = Branch::query()->create(['code' => 'MATCH', 'name' => 'Matching Branch']);
        $warehouse = Warehouse::query()->create(['branch_id' => $branch->id, 'code' => 'MATCH-WH', 'name' => 'Matching Warehouse']);
        $actor = User::query()->create(['name' => 'Matching Actor', 'email' => 'matching-actor@example.test', 'password' => 'StrongPassword!123']);
        $currency = Currency::query()->create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 0]);
        $otherCurrency = Currency::query()->create(['code' => 'USD', 'name' => 'US Dollar', 'decimal_places' => 2]);
        $unit = Unit::query()->create(['code' => 'PCS', 'name' => 'Pieces', 'unit_type' => 'quantity', 'decimal_places' => 0]);
        $category = ProductCategory::query()->create(['code' => 'MATCH-CAT', 'name' => 'Matching Category']);
        $product = Product::query()->create([
            'public_id' => (string) Str::uuid(),
            'code' => 'MATCH-ITEM',
            'name' => 'Matching Item',
            'category_id' => $category->id,
            'product_type' => 'stock',
            'base_unit_id' => $unit->id,
            'tracking_type' => 'none',
            'is_stock_item' => true,
            'is_purchasable' => true,
            'is_sellable' => true,
        ]);
        $supplierGroup = SupplierGroup::query()->create(['code' => 'MATCH-SUP', 'name' => 'Matching Supplier Group']);
        $supplier = Supplier::query()->create([
            'code' => 'MATCH-SUPPLIER',
            'name' => 'Matching Supplier',
            'supplier_group_id' => $supplierGroup->id,
        ]);

        $order = PurchaseOrder::query()->create([
            'document_no' => 'PO-MATCH-001',
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'order_date' => '2026-12-12',
            'expected_date' => '2026-12-12',
            'currency_id' => $overrides['po_currency_id'] ?? $currency->id,
            'exchange_rate' => '1.00000000',
            'status' => 'approved',
            'subtotal' => '100.0000',
            'tax_total' => '0.0000',
            'grand_total' => '100.0000',
            'created_by' => $actor->id,
        ]);
        $poItem = PurchaseOrderItem::query()->create([
            'purchase_order_id' => $order->id,
            'line_no' => 1,
            'product_id' => $product->id,
            'qty_ordered' => '1.000000',
            'qty_received' => '1.000000',
            'qty_invoiced' => '0.000000',
            'unit_id' => $unit->id,
            'unit_price' => '100.0000',
            'discount_rate' => '0.0000',
            'line_total' => '100.0000',
        ]);
        $receipt = GoodsReceipt::query()->create([
            'document_no' => 'GR-MATCH-001',
            'purchase_order_id' => $order->id,
            'branch_id' => $branch->id,
            'warehouse_id' => $warehouse->id,
            'received_at' => '2026-12-12',
            'status' => $overrides['gr_status'] ?? 'posted',
            'created_by' => $actor->id,
        ]);
        $grItem = GoodsReceiptItem::query()->create([
            'goods_receipt_id' => $receipt->id,
            'purchase_order_item_id' => $poItem->id,
            'product_id' => $product->id,
            'unit_id' => $unit->id,
            'qty_received' => '1.000000',
        ]);
        $invoice = PurchaseInvoice::query()->create([
            'document_no' => 'PI-MATCH-001',
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'supplier_invoice_no' => 'SUP-INV-001',
            'invoice_date' => '2026-12-12',
            'due_date' => '2027-01-11',
            'currency_id' => $overrides['invoice_currency_id'] ?? $currency->id,
            'exchange_rate' => '1.00000000',
            'status' => $overrides['invoice_status'] ?? 'draft',
            'subtotal' => '100.0000',
            'tax_total' => '0.0000',
            'grand_total' => '100.0000',
            'matching_status' => 'unmatched',
        ]);
        $invoiceItem = PurchaseInvoiceItem::query()->create([
            'purchase_invoice_id' => $invoice->id,
            'line_no' => 1,
            'product_id' => $product->id,
            'qty' => '1.000000',
            'unit_id' => $unit->id,
            'unit_price' => '100.0000',
            'line_total' => '100.0000',
        ]);

        return compact('branch', 'supplier', 'invoice', 'invoiceItem', 'order', 'poItem', 'receipt', 'grItem', 'currency', 'otherCurrency');
    }

    public function test_matching_allocates_partial_quantity_and_rejects_over_allocation(): void
    {
        $scenario = $this->matchingScenario();
        $service = app(PurchaseInvoiceMatchingService::class);

        $first = $service->allocate(
            $scenario['invoiceItem']->id,
            $scenario['poItem']->id,
            $scenario['grItem']->id,
            '0.400000',
            '40.0000',
        );

        self::assertSame('0.400000', $first->matched_qty);
        self::assertSame('pending_tolerance_review', $first->result_status);

        $second = $service->allocate(
            $scenario['invoiceItem']->id,
            $scenario['poItem']->id,
            $scenario['grItem']->id,
            '0.600000',
            '60.0000',
        );
        self::assertSame('0.600000', $second->matched_qty);
        self::assertCount(2, $scenario['invoice']->matchAllocations()->get());
        self::assertEqualsCanonicalizing([$first->id, $second->id], $scenario['invoice']->matchAllocations()->pluck('three_way_match_allocations.id')->all());

        $this->expectException(ValidationException::class);
        $service->allocate(
            $scenario['invoiceItem']->id,
            $scenario['poItem']->id,
            $scenario['grItem']->id,
            '0.000001',
            '0.0001',
        );
    }




    public function test_matching_caps_shared_purchase_order_and_goods_receipt_across_invoices(): void
    {
        $scenario = $this->matchingScenario();
        $otherInvoice = PurchaseInvoice::query()->create([
            'document_no' => 'PI-MATCH-SECOND',
            'branch_id' => $scenario['invoice']->branch_id,
            'supplier_id' => $scenario['invoice']->supplier_id,
            'supplier_invoice_no' => 'SUP-INV-SECOND',
            'invoice_date' => '2026-12-12',
            'due_date' => '2027-01-11',
            'currency_id' => $scenario['currency']->id,
            'exchange_rate' => '1.00000000',
            'status' => 'draft',
            'subtotal' => '100.0000',
            'tax_total' => '0.0000',
            'grand_total' => '100.0000',
            'matching_status' => 'unmatched',
        ]);
        $otherInvoiceItem = PurchaseInvoiceItem::query()->create([
            'purchase_invoice_id' => $otherInvoice->id,
            'line_no' => 1,
            'product_id' => $scenario['invoiceItem']->product_id,
            'qty' => '1.000000',
            'unit_id' => $scenario['invoiceItem']->unit_id,
            'unit_price' => '100.0000',
            'line_total' => '100.0000',
        ]);
        $service = app(PurchaseInvoiceMatchingService::class);

        $service->allocate(
            $scenario['invoiceItem']->id,
            $scenario['poItem']->id,
            $scenario['grItem']->id,
            '0.600000',
            '60.0000',
        );

        try {
            $service->allocate(
                $otherInvoiceItem->id,
                $scenario['poItem']->id,
                $scenario['grItem']->id,
                '0.500000',
                '50.0000',
            );
            self::fail('Expected shared PO/GR source caps to prevent over-allocation across invoices.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('three_way_match_allocations', 1);
        }
    }

    public function test_matching_caps_shared_purchase_order_and_goods_receipt_across_invoice_lines(): void
    {
        $scenario = $this->matchingScenario();
        $secondInvoiceItem = PurchaseInvoiceItem::query()->create([
            'purchase_invoice_id' => $scenario['invoice']->id,
            'line_no' => 2,
            'product_id' => $scenario['invoiceItem']->product_id,
            'qty' => '1.000000',
            'unit_id' => $scenario['invoiceItem']->unit_id,
            'unit_price' => '100.0000',
            'line_total' => '100.0000',
        ]);
        $service = app(PurchaseInvoiceMatchingService::class);

        $service->allocate(
            $scenario['invoiceItem']->id,
            $scenario['poItem']->id,
            $scenario['grItem']->id,
            '0.600000',
            '60.0000',
        );

        try {
            $service->allocate(
                $secondInvoiceItem->id,
                $scenario['poItem']->id,
                $scenario['grItem']->id,
                '0.500000',
                '50.0000',
            );
            self::fail('Expected shared source quantity to prevent cross-line over-allocation.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('three_way_match_allocations', 1);
            $this->assertDatabaseHas('three_way_match_allocations', [
                'purchase_invoice_item_id' => $scenario['invoiceItem']->id,
                'matched_qty' => '0.600000',
            ]);
        }
    }

    public function test_matching_rejects_invoice_from_a_different_branch_and_creates_no_allocation(): void
    {
        $scenario = $this->matchingScenario();
        $otherBranch = Branch::query()->create(['code' => 'MATCH-OTHER', 'name' => 'Other Branch']);
        $scenario['invoice']->update(['branch_id' => $otherBranch->id]);

        try {
            app(PurchaseInvoiceMatchingService::class)->allocate(
                $scenario['invoiceItem']->id,
                $scenario['poItem']->id,
                $scenario['grItem']->id,
                '1.000000',
                '100.0000',
            );
            self::fail('Expected branch mismatch to be rejected.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('three_way_match_allocations', 0);
        }
    }

    public function test_matching_rejects_invoice_from_a_different_supplier_and_creates_no_allocation(): void
    {
        $scenario = $this->matchingScenario();
        $otherSupplier = Supplier::query()->create([
            'code' => 'MATCH-OTHER-SUP',
            'name' => 'Other Matching Supplier',
            'supplier_group_id' => $scenario['supplier']->supplier_group_id,
        ]);
        $scenario['invoice']->update(['supplier_id' => $otherSupplier->id]);

        try {
            app(PurchaseInvoiceMatchingService::class)->allocate(
                $scenario['invoiceItem']->id,
                $scenario['poItem']->id,
                $scenario['grItem']->id,
                '1.000000',
                '100.0000',
            );
            self::fail('Expected supplier mismatch to be rejected.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('three_way_match_allocations', 0);
        }
    }


    public function test_matching_rejects_negative_amount_without_persisting_allocation(): void
    {
        $scenario = $this->matchingScenario();

        try {
            app(PurchaseInvoiceMatchingService::class)->allocate(
                $scenario['invoiceItem']->id,
                $scenario['poItem']->id,
                $scenario['grItem']->id,
                '0.500000',
                '-0.0100',
            );
            self::fail('Expected negative matched amount to be rejected.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('three_way_match_allocations', 0);
        }
    }

    public function test_matching_rejects_amount_with_more_than_four_decimal_places_without_persisting_allocation(): void
    {
        $scenario = $this->matchingScenario();

        try {
            app(PurchaseInvoiceMatchingService::class)->allocate(
                $scenario['invoiceItem']->id,
                $scenario['poItem']->id,
                $scenario['grItem']->id,
                '0.500000',
                '50.00001',
            );
            self::fail('Expected amount precision to be rejected.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('three_way_match_allocations', 0);
        }
    }

    public function test_matching_rejects_invoice_currency_that_differs_from_purchase_order(): void
    {
        $scenario = $this->matchingScenario();
        $scenario['invoice']->update(['currency_id' => $scenario['otherCurrency']->id]);
        $this->expectException(ValidationException::class);

        app(PurchaseInvoiceMatchingService::class)->allocate(
            $scenario['invoiceItem']->id,
            $scenario['poItem']->id,
            $scenario['grItem']->id,
            '1.000000',
            '100.0000',
        );
    }

    public function test_matching_rejects_goods_receipt_that_is_not_posted(): void
    {
        $scenario = $this->matchingScenario(['gr_status' => 'draft']);
        $this->expectException(ValidationException::class);

        app(PurchaseInvoiceMatchingService::class)->allocate(
            $scenario['invoiceItem']->id,
            $scenario['poItem']->id,
            $scenario['grItem']->id,
            '1.000000',
            '100.0000',
        );
    }

    public function test_matching_rejects_non_draft_purchase_invoice(): void
    {
        $scenario = $this->matchingScenario(['invoice_status' => 'posted']);
        $this->expectException(ValidationException::class);

        app(PurchaseInvoiceMatchingService::class)->allocate(
            $scenario['invoiceItem']->id,
            $scenario['poItem']->id,
            $scenario['grItem']->id,
            '1.000000',
            '100.0000',
        );
    }

    public function test_matching_enforces_purchase_order_quantity_cap_independently(): void
    {
        $scenario = $this->matchingScenario();
        $scenario['poItem']->update(['qty_ordered' => '0.500000']);
        $this->expectException(ValidationException::class);

        app(PurchaseInvoiceMatchingService::class)->allocate(
            $scenario['invoiceItem']->id,
            $scenario['poItem']->id,
            $scenario['grItem']->id,
            '0.600000',
            '60.0000',
        );
    }

    public function test_matching_enforces_goods_receipt_quantity_cap_independently(): void
    {
        $scenario = $this->matchingScenario();
        $scenario['grItem']->update(['qty_received' => '0.500000']);
        $this->expectException(ValidationException::class);

        app(PurchaseInvoiceMatchingService::class)->allocate(
            $scenario['invoiceItem']->id,
            $scenario['poItem']->id,
            $scenario['grItem']->id,
            '0.600000',
            '60.0000',
        );
    }

    public function test_matching_enforces_invoice_line_quantity_cap_independently(): void
    {
        $scenario = $this->matchingScenario();
        $scenario['invoiceItem']->update(['qty' => '0.500000']);
        $this->expectException(ValidationException::class);

        app(PurchaseInvoiceMatchingService::class)->allocate(
            $scenario['invoiceItem']->id,
            $scenario['poItem']->id,
            $scenario['grItem']->id,
            '0.600000',
            '60.0000',
        );
    }

    public function test_matching_rejects_goods_receipt_item_linked_to_another_purchase_order_item(): void
    {
        $scenario = $this->matchingScenario();
        $otherPoItem = PurchaseOrderItem::query()->create([
            'purchase_order_id' => $scenario['order']->id,
            'line_no' => 2,
            'product_id' => $scenario['poItem']->product_id,
            'qty_ordered' => '1.000000',
            'qty_received' => '1.000000',
            'qty_invoiced' => '0.000000',
            'unit_id' => $scenario['poItem']->unit_id,
            'unit_price' => '100.0000',
            'discount_rate' => '0.0000',
            'line_total' => '100.0000',
        ]);

        $this->expectException(ValidationException::class);

        app(PurchaseInvoiceMatchingService::class)->allocate(
            $scenario['invoiceItem']->id,
            $otherPoItem->id,
            $scenario['grItem']->id,
            '0.500000',
            '50.0000',
        );
    }

    public function test_matching_service_opens_dispute_for_draft_invoice(): void
    {
        $scenario = $this->matchingScenario();

        $dispute = app(PurchaseInvoiceMatchingService::class)->openDispute(
            $scenario['invoice']->id,
            null,
            'PRICE_VARIANCE',
            ['note' => 'Supplier invoice price requires review.'],
        );

        self::assertSame($scenario['invoice']->id, $dispute->purchase_invoice_id);
        self::assertNull($dispute->match_allocation_id);
        self::assertSame('PRICE_VARIANCE', $dispute->reason_code);
        self::assertSame('open', $dispute->status);
        self::assertSame(['note' => 'Supplier invoice price requires review.'], $dispute->variance_detail);
        self::assertSame($dispute->id, $scenario['invoice']->matchDisputes()->firstOrFail()->id);
    }

    public function test_matching_service_rejects_dispute_allocation_from_another_invoice(): void
    {
        $scenario = $this->matchingScenario();
        $service = app(PurchaseInvoiceMatchingService::class);
        $allocation = $service->allocate(
            $scenario['invoiceItem']->id,
            $scenario['poItem']->id,
            $scenario['grItem']->id,
            '0.500000',
            '50.0000',
        );

        $otherInvoice = PurchaseInvoice::query()->create([
            'document_no' => 'PI-MATCH-OTHER',
            'branch_id' => $scenario['invoice']->branch_id,
            'supplier_id' => $scenario['invoice']->supplier_id,
            'supplier_invoice_no' => 'SUP-INV-OTHER',
            'invoice_date' => '2026-12-12',
            'due_date' => '2027-01-11',
            'currency_id' => $scenario['currency']->id,
            'exchange_rate' => '1.00000000',
            'status' => 'draft',
            'subtotal' => '50.0000',
            'tax_total' => '0.0000',
            'grand_total' => '50.0000',
            'matching_status' => 'unmatched',
        ]);

        $this->expectException(ValidationException::class);
        $service->openDispute($otherInvoice->id, $allocation->id, 'PRICE_VARIANCE');
    }

    public function test_matching_service_rejects_dispute_for_non_draft_invoice(): void
    {
        $scenario = $this->matchingScenario(['invoice_status' => 'posted']);

        $this->expectException(ValidationException::class);
        app(PurchaseInvoiceMatchingService::class)->openDispute(
            $scenario['invoice']->id,
            null,
            'PRICE_VARIANCE',
        );
    }

}
