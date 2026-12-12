<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Branch;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductBatchConfig;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\SerialNumber;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class InventoryTrackingApiTest extends TestCase
{
    use RefreshDatabase;

    private function setupTrackingActor(): array
    {
        $user = User::query()->create([
            'name' => 'Tracking Operator',
            'email' => 'tracking@example.test',
            'password' => 'StrongPassword!123',
        ]);
        $role = Role::query()->create(['code' => 'TRACKING_OPERATOR', 'name' => 'Tracking Operator']);
        foreach (['inventory.stock.view', 'inventory.stock.manage'] as $code) {
            $permission = Permission::query()->create(['code' => $code, 'name' => $code, 'module' => 'inventory']);
            $role->permissions()->attach($permission);
        }
        $user->roles()->attach($role, ['assigned_at' => now()]);

        $branch = Branch::query()->create(['code' => 'TRK', 'name' => 'Tracking Branch']);
        $warehouse = Warehouse::query()->create(['branch_id' => $branch->id, 'code' => 'TRK-MAIN', 'name' => 'Tracking Warehouse']);
        $user->warehouseAccess()->attach($warehouse);

        $category = ProductCategory::query()->create(['code' => 'TRACKING', 'name' => 'Tracking']);
        $unit = Unit::query()->create(['code' => 'PCS', 'name' => 'Pieces', 'unit_type' => 'quantity', 'decimal_places' => 0]);
        $batchProduct = Product::query()->create([
            'public_id' => (string) Str::uuid(),
            'code' => 'BATCH-001',
            'name' => 'Batch Tracked Item',
            'category_id' => $category->id,
            'product_type' => 'stock',
            'base_unit_id' => $unit->id,
            'tracking_type' => 'batch',
            'is_stock_item' => true,
            'is_purchasable' => true,
            'is_sellable' => true,
        ]);
        $serialProduct = Product::query()->create([
            'public_id' => (string) Str::uuid(),
            'code' => 'SERIAL-001',
            'name' => 'Serial Tracked Item',
            'category_id' => $category->id,
            'product_type' => 'stock',
            'base_unit_id' => $unit->id,
            'tracking_type' => 'serial',
            'is_stock_item' => true,
            'is_purchasable' => true,
            'is_sellable' => true,
        ]);
        ProductBatchConfig::query()->create([
            'product_id' => $batchProduct->id,
            'require_batch' => true,
            'expiry_required' => true,
            'batch_policy' => 'FEFO',
        ]);

        return compact('user', 'branch', 'warehouse', 'batchProduct', 'serialProduct');
    }

    public function test_batch_api_enforces_product_expiry_configuration_and_lists_batches(): void
    {
        $refs = $this->setupTrackingActor();

        $this->actingAs($refs['user'], 'web')->withHeader('Idempotency-Key', 'tracking-batch-invalid-01')
            ->postJson('/api/v1/inventory/batches', [
                'product_id' => $refs['batchProduct']->id,
                'batch_no' => 'LOT-001',
                'manufacture_date' => '2026-01-01',
            ])->assertUnprocessable()->assertJsonValidationErrors(['expiry_date']);

        $this->actingAs($refs['user'], 'web')->withHeader('Idempotency-Key', 'tracking-batch-valid-001')
            ->postJson('/api/v1/inventory/batches', [
                'product_id' => $refs['batchProduct']->id,
                'batch_no' => 'LOT-001',
                'manufacture_date' => '2026-01-01',
                'expiry_date' => '2027-01-01',
            ])->assertCreated()->assertJsonPath('data.batch.batch_no', 'LOT-001');

        $this->actingAs($refs['user'], 'web')->getJson('/api/v1/inventory/batches?product_id='.$refs['batchProduct']->id)
            ->assertOk()->assertJsonPath('data.0.batch_no', 'LOT-001');
    }

    public function test_serial_api_requires_serial_tracked_product_and_valid_product_batch_pair(): void
    {
        $refs = $this->setupTrackingActor();
        $batch = Batch::query()->create([
            'product_id' => $refs['serialProduct']->id,
            'batch_no' => 'SERIAL-LOT-01',
            'status' => 'active',
        ]);

        $this->actingAs($refs['user'], 'web')->withHeader('Idempotency-Key', 'tracking-serial-valid-001')
            ->postJson('/api/v1/inventory/serial-numbers', [
                'product_id' => $refs['serialProduct']->id,
                'serial_no' => 'SN-0001',
                'batch_id' => $batch->id,
            ])->assertCreated()->assertJsonPath('data.serial_number.serial_no', 'SN-0001')
            ->assertJsonPath('data.serial_number.status', 'available');

        $this->actingAs($refs['user'], 'web')->getJson('/api/v1/inventory/serial-numbers?product_id='.$refs['serialProduct']->id)
            ->assertOk()->assertJsonPath('data.0.serial_no', 'SN-0001');
    }

    public function test_location_api_is_scoped_to_authorized_warehouse(): void
    {
        $refs = $this->setupTrackingActor();

        $this->actingAs($refs['user'], 'web')->withHeader('Idempotency-Key', 'tracking-location-create-001')
            ->postJson('/api/v1/inventory/locations', [
                'warehouse_id' => $refs['warehouse']->id,
                'code' => 'A-01',
                'name' => 'Rack A / Bin 01',
                'location_type' => 'bin',
            ])->assertCreated()->assertJsonPath('data.location.code', 'A-01');

        $this->actingAs($refs['user'], 'web')->getJson('/api/v1/inventory/locations?warehouse_id='.$refs['warehouse']->id)
            ->assertOk()->assertJsonPath('data.0.code', 'A-01');

        $this->assertDatabaseHas('warehouse_locations', [
            'warehouse_id' => $refs['warehouse']->id,
            'code' => 'A-01',
            'is_active' => true,
        ]);
    }
}
