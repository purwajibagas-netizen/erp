<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterDataApiTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        $user = User::create(['name' => 'Master Admin', 'email' => 'master-admin@example.test', 'password' => 'StrongPassword!123']);
        $role = Role::create(['code' => 'SUPER_ADMIN', 'name' => 'Super Administrator', 'is_system' => true, 'is_super_admin' => true]);
        $user->roles()->attach($role, ['assigned_at' => now()]);
        return $user;
    }

    public function test_super_admin_can_create_catalog_units_and_stock_product(): void
    {
        $this->actingAs($this->superAdmin(), 'web');

        $category = $this->postJson('/api/v1/master-data/categories', [
            'code' => 'RAW-MAT', 'name' => 'Bahan Baku',
        ])->assertCreated()->json('data.category');

        $brand = $this->postJson('/api/v1/master-data/brands', [
            'code' => 'ACME', 'name' => 'Acme',
        ])->assertCreated()->json('data.brand');

        $unit = $this->postJson('/api/v1/master-data/units', [
            'code' => 'PCS', 'name' => 'Pieces', 'unit_type' => 'quantity', 'decimal_places' => 0,
        ])->assertCreated()->json('data.unit');

        $this->postJson('/api/v1/master-data/products', [
            'code' => 'BOLT-M8', 'name' => 'Baut M8', 'category_id' => $category['id'],
            'brand_id' => $brand['id'], 'product_type' => 'stock', 'base_unit_id' => $unit['id'],
            'tracking_type' => 'batch',
        ])->assertCreated()
            ->assertJsonPath('data.product.code', 'BOLT-M8')
            ->assertJsonPath('data.product.tracking_type', 'batch');

        $this->assertDatabaseHas('products', ['code' => 'BOLT-M8', 'is_stock_item' => true]);
    }

    public function test_stock_product_and_multiple_variants_are_created_in_one_request(): void
    {
        $this->actingAs($this->superAdmin(), 'web');
        $category = $this->postJson('/api/v1/master-data/categories', ['code' => 'APPAREL', 'name' => 'Pakaian'])->json('data.category');
        $unit = $this->postJson('/api/v1/master-data/units', ['code' => 'PCS-MV', 'name' => 'Pieces', 'unit_type' => 'quantity'])->json('data.unit');

        $response = $this->postJson('/api/v1/master-data/products', [
            'code' => 'TSHIRT-01',
            'name' => 'Kaos Polos',
            'category_id' => $category['id'],
            'product_type' => 'stock',
            'base_unit_id' => $unit['id'],
            'tracking_type' => 'none',
            'variants' => [
                ['sku' => 'TSHIRT-01-BLK-S', 'variant_name' => 'Hitam - S', 'attributes' => ['warna' => 'Hitam', 'ukuran' => 'S'], 'is_active' => true],
                ['sku' => 'TSHIRT-01-BLK-M', 'variant_name' => 'Hitam - M', 'attributes' => ['warna' => 'Hitam', 'ukuran' => 'M'], 'is_active' => true],
                ['sku' => 'TSHIRT-01-WHT-S', 'variant_name' => 'Putih - S', 'attributes' => ['warna' => 'Putih', 'ukuran' => 'S'], 'is_active' => false],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.product.code', 'TSHIRT-01')
            ->assertJsonCount(3, 'data.product.variants')
            ->assertJsonFragment(['sku' => 'TSHIRT-01-BLK-S', 'variant_name' => 'Hitam - S'])
            ->assertJsonFragment(['sku' => 'TSHIRT-01-BLK-M', 'variant_name' => 'Hitam - M'])
            ->assertJsonFragment(['sku' => 'TSHIRT-01-WHT-S', 'variant_name' => 'Putih - S', 'is_active' => false]);

        $productId = $response->json('data.product.id');
        $this->assertDatabaseCount('product_variants', 3);
        $this->assertDatabaseHas('product_variants', [
            'product_id' => $productId,
            'sku' => 'TSHIRT-01-BLK-M',
        ]);
    }

    public function test_duplicate_variant_skus_do_not_create_product_or_partial_variants(): void
    {
        $this->actingAs($this->superAdmin(), 'web');
        $category = $this->postJson('/api/v1/master-data/categories', ['code' => 'INVALID-V', 'name' => 'Kategori Uji'])->json('data.category');
        $unit = $this->postJson('/api/v1/master-data/units', ['code' => 'PCS-IV', 'name' => 'Pieces', 'unit_type' => 'quantity'])->json('data.unit');

        $this->postJson('/api/v1/master-data/products', [
            'code' => 'INVALID-PRODUCT',
            'name' => 'Produk tidak valid',
            'category_id' => $category['id'],
            'product_type' => 'stock',
            'base_unit_id' => $unit['id'],
            'variants' => [
                ['sku' => 'DUPLICATE-SKU', 'variant_name' => 'Varian pertama'],
                ['sku' => 'DUPLICATE-SKU', 'variant_name' => 'Varian kedua'],
            ],
        ])->assertUnprocessable();

        $this->assertDatabaseMissing('products', ['code' => 'INVALID-PRODUCT']);
        $this->assertDatabaseCount('product_variants', 0);
    }

    public function test_unit_conversion_requires_same_unit_type_and_positive_factor(): void
    {
        $this->actingAs($this->superAdmin(), 'web');
        $quantity = $this->postJson('/api/v1/master-data/units', ['code' => 'KG', 'name' => 'Kilogram', 'unit_type' => 'mass'])->json('data.unit');
        $length = $this->postJson('/api/v1/master-data/units', ['code' => 'M', 'name' => 'Meter', 'unit_type' => 'length'])->json('data.unit');

        $this->postJson('/api/v1/master-data/unit-conversions', [
            'from_unit_id' => $quantity['id'], 'to_unit_id' => $length['id'],
            'factor' => 1000, 'effective_from' => '2026-01-01',
        ])->assertUnprocessable();

        $this->postJson('/api/v1/master-data/unit-conversions', [
            'from_unit_id' => $quantity['id'], 'to_unit_id' => $quantity['id'],
            'factor' => 0, 'effective_from' => '2026-01-01',
        ])->assertUnprocessable();
    }

    public function test_user_without_master_data_permission_cannot_read_catalog(): void
    {
        $user = User::create(['name' => 'Restricted', 'email' => 'restricted-master@example.test', 'password' => 'StrongPassword!123']);
        $this->actingAs($user, 'web')->getJson('/api/v1/master-data/products')->assertForbidden();
    }

    public function test_stock_product_supports_variants_barcodes_and_batch_configuration(): void
    {
        $this->actingAs($this->superAdmin(), 'web');
        $category = $this->postJson('/api/v1/master-data/categories', ['code' => 'COMP', 'name' => 'Komponen'])->json('data.category');
        $unit = $this->postJson('/api/v1/master-data/units', ['code' => 'PCS2', 'name' => 'Pieces', 'unit_type' => 'quantity'])->json('data.unit');
        $product = $this->postJson('/api/v1/master-data/products', [
            'code' => 'COMP-01', 'name' => 'Komponen 01', 'category_id' => $category['id'],
            'product_type' => 'stock', 'base_unit_id' => $unit['id'], 'tracking_type' => 'batch',
        ])->assertCreated()->json('data.product');

        $this->postJson('/api/v1/master-data/products/'.$product['id'].'/variants', [
            'sku' => 'COMP-01-BLK', 'variant_name' => 'Hitam', 'attributes' => ['color' => 'black'],
        ])->assertCreated()->assertJsonPath('data.variant.sku', 'COMP-01-BLK');

        $this->postJson('/api/v1/master-data/products/'.$product['id'].'/barcodes', [
            'unit_id' => $unit['id'], 'barcode' => '8990000000001', 'is_primary' => true,
        ])->assertCreated()->assertJsonPath('data.barcode.is_primary', true);

        $this->putJson('/api/v1/master-data/products/'.$product['id'].'/batch-config', [
            'require_batch' => true, 'expiry_required' => true, 'batch_policy' => 'FEFO',
        ])->assertOk()->assertJsonPath('data.batch_config.expiry_required', true);

        $this->getJson('/api/v1/master-data/variants')->assertOk()->assertJsonPath('data.0.sku', 'COMP-01-BLK');
        $this->getJson('/api/v1/master-data/barcodes')->assertOk()->assertJsonPath('data.0.barcode', '8990000000001');
        $this->getJson('/api/v1/master-data/batch-configs')->assertOk()->assertJsonPath('data.0.batch_policy', 'FEFO');
    }

    public function test_product_conversion_rejects_overlapping_effective_periods(): void
    {
        $this->actingAs($this->superAdmin(), 'web');
        $category = $this->postJson('/api/v1/master-data/categories', ['code' => 'PACK', 'name' => 'Kemasan'])->json('data.category');
        $piece = $this->postJson('/api/v1/master-data/units', ['code' => 'PCS3', 'name' => 'Pieces', 'unit_type' => 'quantity'])->json('data.unit');
        $box = $this->postJson('/api/v1/master-data/units', ['code' => 'BOX3', 'name' => 'Box', 'unit_type' => 'quantity'])->json('data.unit');
        $product = $this->postJson('/api/v1/master-data/products', [
            'code' => 'PACK-01', 'name' => 'Produk kemasan', 'category_id' => $category['id'],
            'product_type' => 'stock', 'base_unit_id' => $piece['id'],
        ])->json('data.product');
        $payload = ['from_unit_id' => $box['id'], 'to_unit_id' => $piece['id'], 'factor' => 12, 'effective_from' => '2026-01-01', 'effective_until' => '2026-12-31'];
        $this->postJson('/api/v1/master-data/products/'.$product['id'].'/uom-conversions', $payload)->assertCreated();
        $this->postJson('/api/v1/master-data/products/'.$product['id'].'/uom-conversions', $payload)->assertUnprocessable();
    }

    public function test_customer_supplier_and_commercial_master_data_workflows(): void
    {
        $this->actingAs($this->superAdmin(), 'web');
        $customerGroup = $this->postJson('/api/v1/master-data/customer-groups', ['code' => 'RETAIL', 'name' => 'Retail'])->assertCreated()->json('data.group');
        $supplierGroup = $this->postJson('/api/v1/master-data/supplier-groups', ['code' => 'LOCAL', 'name' => 'Supplier Lokal'])->assertCreated()->json('data.group');
        $customer = $this->postJson('/api/v1/master-data/customers', [
            'code' => 'CUST-001', 'name' => 'Pelanggan Satu', 'customer_group_id' => $customerGroup['id'],
            'credit_limit' => 1000000, 'payment_terms_days' => '30',
        ])->assertCreated()->json('data.customer');
        $supplier = $this->postJson('/api/v1/master-data/suppliers', [
            'code' => 'SUP-001', 'name' => 'Supplier Satu', 'supplier_group_id' => $supplierGroup['id'],
            'payment_terms_days' => '14',
        ])->assertCreated()->json('data.supplier');

        $category = $this->postJson('/api/v1/master-data/categories', ['code' => 'SALEABLE', 'name' => 'Barang Jual'])->json('data.category');
        $unit = $this->postJson('/api/v1/master-data/units', ['code' => 'PCS4', 'name' => 'Pieces', 'unit_type' => 'quantity'])->json('data.unit');
        $product = $this->postJson('/api/v1/master-data/products', [
            'code' => 'SALE-01', 'name' => 'Produk Jual', 'category_id' => $category['id'],
            'product_type' => 'stock', 'base_unit_id' => $unit['id'],
        ])->json('data.product');

        $this->postJson('/api/v1/master-data/supplier-products', [
            'supplier_id' => $supplier['id'], 'product_id' => $product['id'], 'supplier_sku' => 'SUP-SALE-01',
            'last_price' => 125.5, 'lead_time_days' => 5, 'min_order_qty' => 10, 'is_preferred' => true,
        ])->assertCreated()->assertJsonPath('data.supplier_product.is_preferred', true);

        $currency = $this->postJson('/api/v1/organization/currencies', ['code' => 'IDR', 'name' => 'Rupiah', 'symbol' => 'Rp'])->assertCreated()->json('data');
        $priceList = $this->postJson('/api/v1/master-data/price-lists', [
            'code' => 'RETAIL-IDR', 'name' => 'Harga Retail IDR', 'currency_id' => $currency['id'],
            'valid_from' => '2026-01-01', 'valid_until' => '2026-12-31',
        ])->assertCreated()->json('data.price_list');
        $this->postJson('/api/v1/master-data/price-lists/'.$priceList['id'].'/items', [
            'product_id' => $product['id'], 'unit_id' => $unit['id'], 'min_qty' => 1,
            'unit_price' => 250, 'discount_rate' => 0.05,
        ])->assertCreated()->assertJsonPath('data.item.unit_price', '250.000000');
        $this->getJson('/api/v1/master-data/price-lists/'.$priceList['id'].'/items')
            ->assertOk()->assertJsonPath('data.0.product.code', 'SALE-01')
            ->assertJsonPath('data.0.unit.code', 'PCS4');

        $this->getJson('/api/v1/master-data/customers')->assertOk()->assertJsonPath('data.0.code', 'CUST-001');
        $this->getJson('/api/v1/master-data/suppliers')->assertOk()->assertJsonPath('data.0.code', 'SUP-001');
        $this->getJson('/api/v1/master-data/supplier-products')->assertOk()->assertJsonPath('data.0.supplier_sku', 'SUP-SALE-01');
        $this->getJson('/api/v1/master-data/price-lists')->assertOk()->assertJsonPath('data.0.code', 'RETAIL-IDR');
        $this->assertDatabaseHas('customers', ['id' => $customer['id'], 'credit_limit' => 1000000]);
    }

    public function test_commercial_master_data_records_and_groups_can_be_updated(): void
    {
        $this->actingAs($this->superAdmin(), 'web');

        $customerGroup = $this->postJson('/api/v1/master-data/customer-groups', ['code' => 'CG-OLD', 'name' => 'Old Customer Group'])->assertCreated()->json('data.group');
        $supplierGroup = $this->postJson('/api/v1/master-data/supplier-groups', ['code' => 'SG-OLD', 'name' => 'Old Supplier Group'])->assertCreated()->json('data.group');
        $customer = $this->postJson('/api/v1/master-data/customers', ['code' => 'C-OLD', 'name' => 'Old Customer', 'customer_group_id' => $customerGroup['id']])->assertCreated()->json('data.customer');
        $supplier = $this->postJson('/api/v1/master-data/suppliers', ['code' => 'S-OLD', 'name' => 'Old Supplier', 'supplier_group_id' => $supplierGroup['id']])->assertCreated()->json('data.supplier');

        $this->patchJson('/api/v1/master-data/customer-groups/'.$customerGroup['id'], ['code' => 'CG-NEW', 'name' => 'New Customer Group'])->assertOk()->assertJsonPath('data.group.code', 'CG-NEW');
        $this->patchJson('/api/v1/master-data/supplier-groups/'.$supplierGroup['id'], ['name' => 'New Supplier Group'])->assertOk()->assertJsonPath('data.group.name', 'New Supplier Group');
        $this->patchJson('/api/v1/master-data/customers/'.$customer['id'], ['name' => 'Updated Customer', 'email' => 'updated-customer@example.test'])->assertOk()->assertJsonPath('data.customer.name', 'Updated Customer');
        $this->patchJson('/api/v1/master-data/suppliers/'.$supplier['id'], ['name' => 'Updated Supplier', 'is_active' => false])->assertOk()->assertJsonPath('data.supplier.name', 'Updated Supplier')->assertJsonPath('data.supplier.is_active', false);

        $this->assertDatabaseHas('customers', ['id' => $customer['id'], 'name' => 'Updated Customer']);
        $this->assertDatabaseHas('suppliers', ['id' => $supplier['id'], 'name' => 'Updated Supplier', 'is_active' => false]);
    }

    public function test_supplier_product_attributes_can_be_updated_and_preferred_status_is_scoped_to_product(): void
    {
        $this->actingAs($this->superAdmin(), 'web');
        $group = $this->postJson('/api/v1/master-data/supplier-groups', ['code' => 'UPD-GRP', 'name' => 'Update Group'])->assertCreated()->json('data.group');
        $supplierOne = $this->postJson('/api/v1/master-data/suppliers', ['code' => 'UPD-SUP-1', 'name' => 'Supplier One', 'supplier_group_id' => $group['id']])->assertCreated()->json('data.supplier');
        $supplierTwo = $this->postJson('/api/v1/master-data/suppliers', ['code' => 'UPD-SUP-2', 'name' => 'Supplier Two', 'supplier_group_id' => $group['id']])->assertCreated()->json('data.supplier');
        $category = $this->postJson('/api/v1/master-data/categories', ['code' => 'UPD-CAT', 'name' => 'Update Category'])->assertCreated()->json('data.category');
        $unit = $this->postJson('/api/v1/master-data/units', ['code' => 'UPD-PCS', 'name' => 'Pieces', 'unit_type' => 'quantity'])->assertCreated()->json('data.unit');
        $product = $this->postJson('/api/v1/master-data/products', ['code' => 'UPD-PROD', 'name' => 'Update Product', 'category_id' => $category['id'], 'product_type' => 'stock', 'base_unit_id' => $unit['id']])->assertCreated()->json('data.product');

        $first = $this->postJson('/api/v1/master-data/supplier-products', ['supplier_id' => $supplierOne['id'], 'product_id' => $product['id'], 'supplier_sku' => 'SKU-1', 'last_price' => 10, 'lead_time_days' => 2, 'min_order_qty' => 1, 'is_preferred' => true])->assertCreated()->json('data.supplier_product');
        $second = $this->postJson('/api/v1/master-data/supplier-products', ['supplier_id' => $supplierTwo['id'], 'product_id' => $product['id'], 'supplier_sku' => 'SKU-2', 'last_price' => 12, 'lead_time_days' => 3, 'min_order_qty' => 2])->assertCreated()->json('data.supplier_product');

        $this->patchJson('/api/v1/master-data/supplier-products/'.$second['id'], ['supplier_sku' => 'SKU-2-UPDATED', 'last_price' => 11.5, 'is_preferred' => true])
            ->assertOk()->assertJsonPath('data.supplier_product.supplier_sku', 'SKU-2-UPDATED')
            ->assertJsonPath('data.supplier_product.is_preferred', true);
        $this->assertDatabaseHas('supplier_products', ['id' => $first['id'], 'is_preferred' => false]);
        $this->assertDatabaseHas('supplier_products', ['id' => $second['id'], 'supplier_sku' => 'SKU-2-UPDATED', 'is_preferred' => true]);
    }

    public function test_preferred_supplier_is_unique_per_product_not_per_supplier(): void
    {
        $this->actingAs($this->superAdmin(), 'web');
        $group = $this->postJson('/api/v1/master-data/supplier-groups', ['code' => 'PREF-GRP', 'name' => 'Preferred Group'])->assertCreated()->json('data.group');
        $supplierOne = $this->postJson('/api/v1/master-data/suppliers', ['code' => 'PREF-SUP-1', 'name' => 'Supplier One', 'supplier_group_id' => $group['id']])->assertCreated()->json('data.supplier');
        $supplierTwo = $this->postJson('/api/v1/master-data/suppliers', ['code' => 'PREF-SUP-2', 'name' => 'Supplier Two', 'supplier_group_id' => $group['id']])->assertCreated()->json('data.supplier');
        $category = $this->postJson('/api/v1/master-data/categories', ['code' => 'PREF-CAT', 'name' => 'Preferred Category'])->assertCreated()->json('data.category');
        $unit = $this->postJson('/api/v1/master-data/units', ['code' => 'PREF-PCS', 'name' => 'Pieces', 'unit_type' => 'quantity'])->assertCreated()->json('data.unit');
        $productOne = $this->postJson('/api/v1/master-data/products', ['code' => 'PREF-P1', 'name' => 'Product One', 'category_id' => $category['id'], 'product_type' => 'stock', 'base_unit_id' => $unit['id']])->assertCreated()->json('data.product');
        $productTwo = $this->postJson('/api/v1/master-data/products', ['code' => 'PREF-P2', 'name' => 'Product Two', 'category_id' => $category['id'], 'product_type' => 'stock', 'base_unit_id' => $unit['id']])->assertCreated()->json('data.product');

        $payload = ['supplier_sku' => 'SKU-PREF', 'last_price' => 10, 'lead_time_days' => 2, 'min_order_qty' => 1, 'is_preferred' => true];
        $this->postJson('/api/v1/master-data/supplier-products', $payload + ['supplier_id' => $supplierOne['id'], 'product_id' => $productOne['id']])->assertCreated();
        $this->postJson('/api/v1/master-data/supplier-products', $payload + ['supplier_id' => $supplierOne['id'], 'product_id' => $productTwo['id']])->assertCreated();
        $this->postJson('/api/v1/master-data/supplier-products', $payload + ['supplier_id' => $supplierTwo['id'], 'product_id' => $productOne['id']])->assertCreated();

        $this->assertDatabaseHas('supplier_products', ['supplier_id' => $supplierOne['id'], 'product_id' => $productOne['id'], 'is_preferred' => false]);
        $this->assertDatabaseHas('supplier_products', ['supplier_id' => $supplierTwo['id'], 'product_id' => $productOne['id'], 'is_preferred' => true]);
        $this->assertDatabaseHas('supplier_products', ['supplier_id' => $supplierOne['id'], 'product_id' => $productTwo['id'], 'is_preferred' => true]);
    }

    public function test_non_stock_product_cannot_enable_inventory_tracking(): void
    {
        $this->actingAs($this->superAdmin(), 'web');
        $category = $this->postJson('/api/v1/master-data/categories', ['code' => 'SERVICES', 'name' => 'Jasa'])->json('data.category');
        $unit = $this->postJson('/api/v1/master-data/units', ['code' => 'HOUR', 'name' => 'Hour', 'unit_type' => 'time'])->json('data.unit');

        $this->postJson('/api/v1/master-data/products', [
            'code' => 'CONSULT', 'name' => 'Consulting', 'category_id' => $category['id'],
            'product_type' => 'service', 'base_unit_id' => $unit['id'], 'tracking_type' => 'batch',
        ])->assertCreated()->assertJsonPath('data.product.tracking_type', 'none')
            ->assertJsonPath('data.product.is_stock_item', false);
    }

    public function test_customer_price_list_header_can_be_updated_without_changing_its_identity(): void
    {
        $this->actingAs($this->superAdmin(), 'web');
        $currency = $this->postJson('/api/v1/organization/currencies', ['code' => 'IDR', 'name' => 'Rupiah', 'symbol' => 'Rp'])->assertCreated()->json('data');
        $priceList = $this->postJson('/api/v1/master-data/price-lists', [
            'code' => 'RETAIL-EDIT', 'name' => 'Retail Lama', 'currency_id' => $currency['id'],
            'valid_from' => '2026-01-01', 'valid_until' => '2026-12-31',
        ])->assertCreated()->json('data.price_list');

        $this->patchJson('/api/v1/master-data/price-lists/'.$priceList['id'], [
            'name' => 'Retail Revisi', 'valid_from' => '2026-02-01', 'is_active' => false,
        ])->assertOk()
            ->assertJsonPath('data.price_list.id', $priceList['id'])
            ->assertJsonPath('data.price_list.code', 'RETAIL-EDIT')
            ->assertJsonPath('data.price_list.name', 'Retail Revisi')
            ->assertJsonPath('data.price_list.valid_from', '2026-02-01T00:00:00.000000Z')
            ->assertJsonPath('data.price_list.valid_until', '2026-12-31T00:00:00.000000Z')
            ->assertJsonPath('data.price_list.is_active', false);

        $this->patchJson('/api/v1/master-data/price-lists/'.$priceList['id'], [
            'valid_from' => '2027-01-01',
        ])->assertUnprocessable()->assertJsonValidationErrors('valid_until');

        $this->assertDatabaseHas('customer_price_lists', [
            'id' => $priceList['id'], 'name' => 'Retail Revisi', 'valid_from' => '2026-02-01 00:00:00',
        ]);
    }



    public function test_customer_price_list_item_can_be_updated_and_must_belong_to_the_selected_price_list(): void
    {
        $this->actingAs($this->superAdmin(), 'web');
        $category = $this->postJson('/api/v1/master-data/categories', ['code' => 'PLI-CAT', 'name' => 'Price Item Category'])->assertCreated()->json('data.category');
        $unit = $this->postJson('/api/v1/master-data/units', ['code' => 'PLI-PCS', 'name' => 'Pieces', 'unit_type' => 'quantity'])->assertCreated()->json('data.unit');
        $unitTwo = $this->postJson('/api/v1/master-data/units', ['code' => 'PLI-BOX', 'name' => 'Box', 'unit_type' => 'quantity'])->assertCreated()->json('data.unit');
        $product = $this->postJson('/api/v1/master-data/products', ['code' => 'PLI-PROD', 'name' => 'Price Item Product', 'category_id' => $category['id'], 'product_type' => 'stock', 'base_unit_id' => $unit['id']])->assertCreated()->json('data.product');
        $variant = $this->postJson('/api/v1/master-data/products/'.$product['id'].'/variants', ['sku' => 'PLI-PROD-RED', 'variant_name' => 'Red'])->assertCreated()->json('data.variant');
        $currency = $this->postJson('/api/v1/organization/currencies', ['code' => 'IDR', 'name' => 'Rupiah', 'symbol' => 'Rp'])->assertCreated()->json('data');
        $priceList = $this->postJson('/api/v1/master-data/price-lists', ['code' => 'PLI-LIST-1', 'name' => 'Price Item List 1', 'currency_id' => $currency['id'], 'valid_from' => '2026-01-01', 'valid_until' => '2026-12-31'])->assertCreated()->json('data.price_list');
        $otherList = $this->postJson('/api/v1/master-data/price-lists', ['code' => 'PLI-LIST-2', 'name' => 'Price Item List 2', 'currency_id' => $currency['id'], 'valid_from' => '2026-01-01', 'valid_until' => '2026-12-31'])->assertCreated()->json('data.price_list');
        $item = $this->postJson('/api/v1/master-data/price-lists/'.$priceList['id'].'/items', ['product_id' => $product['id'], 'unit_id' => $unit['id'], 'min_qty' => 1, 'unit_price' => 100, 'discount_rate' => 0.05])->assertCreated()->json('data.item');

        $this->patchJson('/api/v1/master-data/price-lists/'.$priceList['id'].'/items/'.$item['id'], [
            'variant_id' => $variant['id'], 'unit_id' => $unitTwo['id'], 'min_qty' => 5, 'unit_price' => 125, 'discount_rate' => 0.1,
        ])->assertOk()
            ->assertJsonPath('data.item.id', $item['id'])
            ->assertJsonPath('data.item.variant.id', $variant['id'])
            ->assertJsonPath('data.item.unit.id', $unitTwo['id'])
            ->assertJsonPath('data.item.min_qty', '5.000000')
            ->assertJsonPath('data.item.unit_price', '125.000000')
            ->assertJsonPath('data.item.discount_rate', '0.100000');

        $this->patchJson('/api/v1/master-data/price-lists/'.$priceList['id'].'/items/'.$item['id'], [
            'product_id' => $product['id'] + 999, 'variant_id' => $variant['id'],
        ])->assertUnprocessable()->assertJsonValidationErrors('product_id');

        $this->patchJson('/api/v1/master-data/price-lists/'.$otherList['id'].'/items/'.$item['id'], [
            'unit_price' => 150,
        ])->assertNotFound();

        $this->assertDatabaseHas('customer_price_list_items', [
            'id' => $item['id'], 'price_list_id' => $priceList['id'], 'unit_price' => '125.000000',
        ]);
    }



    public function test_product_valuation_method_rejects_mwa_until_runtime_support_is_available(): void
    {
        $this->actingAs($this->superAdmin(), 'web');
        $category = $this->postJson('/api/v1/master-data/categories', ['code' => 'VAL-CAT', 'name' => 'Valuation'])->assertCreated()->json('data.category');
        $unit = $this->postJson('/api/v1/master-data/units', ['code' => 'VAL-PCS', 'name' => 'Pieces', 'unit_type' => 'quantity'])->assertCreated()->json('data.unit');

        $this->postJson('/api/v1/master-data/products', [
            'code' => 'VAL-MWA-NEW', 'name' => 'Unsupported MWA Product', 'category_id' => $category['id'],
            'product_type' => 'stock', 'base_unit_id' => $unit['id'], 'valuation_method' => 'mwa',
        ])->assertUnprocessable()->assertJsonValidationErrors('valuation_method');
        $this->assertDatabaseMissing('products', ['code' => 'VAL-MWA-NEW']);

        $product = $this->postJson('/api/v1/master-data/products', [
            'code' => 'VAL-FIFO', 'name' => 'FIFO Product', 'category_id' => $category['id'],
            'product_type' => 'stock', 'base_unit_id' => $unit['id'], 'valuation_method' => 'fifo',
        ])->assertCreated()->json('data.product');
        $this->assertDatabaseHas('products', ['id' => $product['id'], 'valuation_method' => 'fifo']);

        $this->patchJson('/api/v1/master-data/products/'.$product['id'], ['valuation_method' => 'mwa'])
            ->assertUnprocessable()->assertJsonValidationErrors('valuation_method');
        $this->assertDatabaseHas('products', ['id' => $product['id'], 'valuation_method' => 'fifo']);
    }

}
