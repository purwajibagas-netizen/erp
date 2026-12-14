<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Currency;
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

    private function createInvoice(array $f, string $price = '10.0000'): PurchaseInvoice
    {
        $response = $this->actingAs($f['user'], 'web')->withHeader('Idempotency-Key', 'purchase-invoice-' . $price)
            ->postJson('/api/v1/purchasing/purchase-invoices', [
                'branch_id' => $f['branch']->id, 'supplier_id' => $f['supplier']->id,
                'supplier_invoice_no' => 'SUP-INV-' . str_replace('.', '-', $price),
                'invoice_date' => '2026-12-14', 'due_date' => '2027-01-14',
                'currency_id' => $f['currency']->id,
                'items' => [['product_id' => $f['product']->id, 'unit_id' => $f['unit']->id, 'qty' => '5.000000', 'unit_price' => $price]],
            ])->assertCreated();
        return PurchaseInvoice::query()->with('items')->findOrFail($response->json('data.purchase_invoice.id'));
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
}
