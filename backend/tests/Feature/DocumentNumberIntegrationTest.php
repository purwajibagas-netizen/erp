<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\DocumentSequence;
use App\Models\FinancialYear;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierGroup;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class DocumentNumberIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private function actor(array $permissions): User
    {
        $user = User::create(['name' => 'Order Operator', 'email' => 'docnumber@example.test', 'password' => 'StrongPassword!123']);
        $role = Role::create(['code' => 'DOCNUMBER_OPERATOR', 'name' => 'Document Number Operator']);
        foreach ($permissions as $code) {
            $permission = Permission::create(['code' => $code, 'name' => $code, 'module' => 'orders']);
            $role->permissions()->attach($permission);
        }
        $user->roles()->attach($role, ['assigned_at' => now()]);

        return $user;
    }

    private function references(): array
    {
        $branch = Branch::create(['code' => 'JKT', 'name' => 'Jakarta']);
        $warehouse = Warehouse::create(['branch_id' => $branch->id, 'code' => 'JKT-MAIN', 'name' => 'Jakarta Main']);
        $currency = Currency::create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 0]);
        $unit = Unit::create(['code' => 'PCS', 'name' => 'Pieces', 'unit_type' => 'quantity', 'decimal_places' => 0]);
        $category = ProductCategory::create(['code' => 'GENERAL', 'name' => 'General']);
        $product = Product::create([
            'public_id' => (string) Str::uuid(), 'code' => 'ITEM-1', 'name' => 'Item 1',
            'category_id' => $category->id, 'product_type' => 'stock', 'base_unit_id' => $unit->id,
            'tracking_type' => 'none', 'is_stock_item' => true, 'is_purchasable' => true, 'is_sellable' => true,
        ]);
        $customerGroup = CustomerGroup::create(['code' => 'RETAIL', 'name' => 'Retail']);
        $customer = Customer::create(['code' => 'CUST-1', 'name' => 'Customer', 'customer_group_id' => $customerGroup->id]);
        $supplierGroup = SupplierGroup::create(['code' => 'LOCAL', 'name' => 'Local']);
        $supplier = Supplier::create(['code' => 'SUP-1', 'name' => 'Supplier', 'supplier_group_id' => $supplierGroup->id]);

        return compact('branch', 'warehouse', 'currency', 'unit', 'product', 'customer', 'supplier');
    }

    private function financialYear(): FinancialYear
    {
        return FinancialYear::query()->create([
            'name' => 'FY2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'status' => 'open',
        ]);
    }

    private function createSequence(string $documentType, FinancialYear $financialYear, array $overrides = []): DocumentSequence
    {
        return DocumentSequence::query()->create(array_merge([
            'document_type' => $documentType,
            'branch_id' => null,
            'financial_year_id' => $financialYear->id,
            'prefix' => strtoupper($documentType === 'sales_order' ? 'SO' : 'PO'),
            'period_format' => 'year',
            'reset_policy' => 'year',
            'next_number' => 1,
            'padding' => 4,
            'is_active' => true,
        ], $overrides));
    }

    private function salesOrderPayload(array $refs): array
    {
        return [
            'branch_id' => $refs['branch']->id,
            'customer_id' => $refs['customer']->id,
            'order_date' => '2026-06-15',
            'currency_id' => $refs['currency']->id,
            'items' => [
                ['product_id' => $refs['product']->id, 'qty_ordered' => '2', 'unit_id' => $refs['unit']->id, 'unit_price' => '100'],
            ],
        ];
    }

    private function purchaseOrderPayload(array $refs): array
    {
        return [
            'branch_id' => $refs['branch']->id,
            'warehouse_id' => $refs['warehouse']->id,
            'supplier_id' => $refs['supplier']->id,
            'order_date' => '2026-06-15',
            'expected_date' => '2026-06-20',
            'currency_id' => $refs['currency']->id,
            'items' => [
                ['product_id' => $refs['product']->id, 'qty_ordered' => '2', 'unit_id' => $refs['unit']->id, 'unit_price' => '100'],
            ],
        ];
    }

    public function test_sales_order_receives_final_number_from_configured_sequence(): void
    {
        $refs = $this->references();
        $financialYear = $this->financialYear();
        $this->createSequence('sales_order', $financialYear);
        $user = $this->actor(['sales.orders.manage']);
        $user->branchAccess()->attach($refs['branch']);

        $this->actingAs($user, 'web')
            ->withHeader('Idempotency-Key', 'docnum-sales-order-0001')
            ->postJson('/api/v1/sales/orders', $this->salesOrderPayload($refs))
            ->assertCreated()
            ->assertJsonPath('data.sales_order.document_no', 'SO/FY2026/0001');

        $this->assertDatabaseHas('document_sequences', ['document_type' => 'sales_order', 'next_number' => 2]);
    }

    public function test_purchase_order_receives_final_number_from_configured_sequence(): void
    {
        $refs = $this->references();
        $financialYear = $this->financialYear();
        $this->createSequence('purchase_order', $financialYear);
        $user = $this->actor(['purchasing.orders.manage']);
        $user->branchAccess()->attach($refs['branch']);

        $this->actingAs($user, 'web')
            ->withHeader('Idempotency-Key', 'docnum-purchase-order-0001')
            ->postJson('/api/v1/purchasing/orders', $this->purchaseOrderPayload($refs))
            ->assertCreated()
            ->assertJsonPath('data.purchase_order.document_no', 'PO/FY2026/0001');

        $this->assertDatabaseHas('document_sequences', ['document_type' => 'purchase_order', 'next_number' => 2]);
    }

    public function test_branch_specific_sequence_takes_precedence_over_global_one(): void
    {
        $refs = $this->references();
        $financialYear = $this->financialYear();
        $this->createSequence('sales_order', $financialYear, ['prefix' => 'SO', 'next_number' => 1]);
        $this->createSequence('sales_order', $financialYear, [
            'branch_id' => $refs['branch']->id,
            'prefix' => 'SOJKT',
            'next_number' => 10,
        ]);
        $user = $this->actor(['sales.orders.manage']);
        $user->branchAccess()->attach($refs['branch']);

        $this->actingAs($user, 'web')
            ->withHeader('Idempotency-Key', 'docnum-sales-order-branch-0001')
            ->postJson('/api/v1/sales/orders', $this->salesOrderPayload($refs))
            ->assertCreated()
            ->assertJsonPath('data.sales_order.document_no', 'SOJKT/FY2026/0010');
    }

    public function test_sales_order_falls_back_to_draft_identifier_without_financial_year(): void
    {
        $refs = $this->references();
        $user = $this->actor(['sales.orders.manage']);
        $user->branchAccess()->attach($refs['branch']);

        $response = $this->actingAs($user, 'web')
            ->withHeader('Idempotency-Key', 'docnum-sales-order-fallback-0001')
            ->postJson('/api/v1/sales/orders', $this->salesOrderPayload($refs))
            ->assertCreated();

        $this->assertStringStartsWith('SO-DRAFT-', $response->json('data.sales_order.document_no'));
    }

    public function test_sales_order_falls_back_to_draft_identifier_without_sequence(): void
    {
        $refs = $this->references();
        $this->financialYear(); // Financial year exists but no sequence is configured.
        $user = $this->actor(['sales.orders.manage']);
        $user->branchAccess()->attach($refs['branch']);

        $response = $this->actingAs($user, 'web')
            ->withHeader('Idempotency-Key', 'docnum-sales-order-fallback-0002')
            ->postJson('/api/v1/sales/orders', $this->salesOrderPayload($refs))
            ->assertCreated();

        $this->assertStringStartsWith('SO-DRAFT-', $response->json('data.sales_order.document_no'));
    }

    public function test_purchase_order_falls_back_to_draft_identifier_without_financial_year(): void
    {
        $refs = $this->references();
        $user = $this->actor(['purchasing.orders.manage']);
        $user->branchAccess()->attach($refs['branch']);

        $response = $this->actingAs($user, 'web')
            ->withHeader('Idempotency-Key', 'docnum-purchase-order-fallback-0001')
            ->postJson('/api/v1/purchasing/orders', $this->purchaseOrderPayload($refs))
            ->assertCreated();

        $this->assertStringStartsWith('PO-DRAFT-', $response->json('data.purchase_order.document_no'));
    }

    public function test_explicit_document_no_from_client_is_respected(): void
    {
        $refs = $this->references();
        $financialYear = $this->financialYear();
        $this->createSequence('sales_order', $financialYear);
        $user = $this->actor(['sales.orders.manage']);
        $user->branchAccess()->attach($refs['branch']);

        $payload = $this->salesOrderPayload($refs);
        $payload['document_no'] = 'SO/MANUAL/0001';

        $this->actingAs($user, 'web')
            ->withHeader('Idempotency-Key', 'docnum-sales-order-manual-0001')
            ->postJson('/api/v1/sales/orders', $payload)
            ->assertCreated()
            ->assertJsonPath('data.sales_order.document_no', 'SO/MANUAL/0001');
    }
}
