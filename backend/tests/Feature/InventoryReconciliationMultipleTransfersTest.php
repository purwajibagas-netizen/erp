<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\StockBalance;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class InventoryReconciliationMultipleTransfersTest extends TestCase
{
    use RefreshDatabase;

    public function test_reconciliation_aggregates_multiple_transfer_lines_and_reports_remaining_in_transit_difference(): void
    {
        $user = User::create([
            'name' => 'Transfer Reconciliation Operator',
            'email' => 'transfer-reconciliation@example.test',
            'password' => 'StrongPassword!123',
        ]);
        $role = Role::create(['code' => 'TR-RECON-ROLE', 'name' => 'Transfer Reconciliation Operator']);
        foreach (['inventory.stock.view', 'inventory.stock.manage', 'inventory.transfers.view', 'inventory.transfers.manage'] as $code) {
            $role->permissions()->attach(Permission::create([
                'code' => $code,
                'name' => $code,
                'module' => 'inventory',
            ]));
        }
        $user->roles()->attach($role, ['assigned_at' => now()]);

        $sourceBranch = Branch::create(['code' => 'TR-RECON-A', 'name' => 'Transfer Reconciliation Source']);
        $destinationBranch = Branch::create(['code' => 'TR-RECON-B', 'name' => 'Transfer Reconciliation Destination']);
        $source = Warehouse::create([
            'branch_id' => $sourceBranch->id,
            'code' => 'TR-RECON-WH-A',
            'name' => 'Transfer Reconciliation Source Warehouse',
        ]);
        $destination = Warehouse::create([
            'branch_id' => $destinationBranch->id,
            'code' => 'TR-RECON-WH-B',
            'name' => 'Transfer Reconciliation Destination Warehouse',
        ]);
        $user->branchAccess()->attach([$sourceBranch->id, $destinationBranch->id]);
        $user->warehouseAccess()->attach([$source->id, $destination->id]);

        $category = ProductCategory::create(['code' => 'TR-RECON-CAT', 'name' => 'Transfer Reconciliation']);
        $unit = Unit::create(['code' => 'TR-RECON-PCS', 'name' => 'Pieces', 'unit_type' => 'quantity', 'decimal_places' => 0]);
        $product = Product::create([
            'public_id' => (string) Str::uuid(),
            'code' => 'TR-RECON-ITEM',
            'name' => 'Transfer Reconciliation Item',
            'category_id' => $category->id,
            'product_type' => 'stock',
            'base_unit_id' => $unit->id,
            'tracking_type' => 'none',
            'is_stock_item' => true,
            'is_purchasable' => true,
            'is_sellable' => true,
        ]);

        $this->actingAs($user, 'web')->withHeader('Idempotency-Key', 'tr-recon-opening-001')
            ->postJson('/api/v1/inventory/adjustments', [
                'warehouse_id' => $source->id,
                'product_id' => $product->id,
                'direction' => 'in',
                'unit_cost_base' => '1.25000000',
                'source_reference' => 'TEST-COST-EVIDENCE',
                'quantity' => '10.000000',
                'reason' => 'Opening stock for multiple transfer reconciliation',
            ])->assertCreated();

        $createTransfer = function (string $key, string $quantity) use ($source, $destination, $product): int {
            $response = $this->withHeader('Idempotency-Key', $key)
                ->postJson('/api/v1/inventory/transfers', [
                    'source_warehouse_id' => $source->id,
                    'destination_warehouse_id' => $destination->id,
                    'items' => [[
                        'product_id' => $product->id,
                        'quantity' => $quantity,
                    ]],
                ])->assertCreated()->assertJsonPath('data.stock_transfer.status', 'draft');

            return (int) $response->json('data.stock_transfer.id');
        };

        $firstTransferId = $createTransfer('tr-recon-create-001', '4.000000');
        $secondTransferId = $createTransfer('tr-recon-create-002', '3.000000');

        $this->withHeader('Idempotency-Key', 'tr-recon-dispatch-001')
            ->postJson("/api/v1/inventory/transfers/{$firstTransferId}/dispatch")
            ->assertOk();
        $this->withHeader('Idempotency-Key', 'tr-recon-dispatch-002')
            ->postJson("/api/v1/inventory/transfers/{$secondTransferId}/dispatch")
            ->assertOk();
        $this->withHeader('Idempotency-Key', 'tr-recon-receive-002')
            ->postJson("/api/v1/inventory/transfers/{$secondTransferId}/receive")
            ->assertOk();

        $sourceBalance = StockBalance::query()
            ->where('warehouse_id', $source->id)
            ->where('product_id', $product->id)
            ->firstOrFail();

        // One transfer remains fully in transit (4 units). Corrupt only the
        // operational in-transit balance so reconciliation must detect +1.
        $sourceBalance->update(['qty_in_transit' => '5.000000']);

        $response = $this->getJson('/api/v1/inventory/reconciliation')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $item = $response->json('data.0');
        $this->assertSame($sourceBalance->stock_dimension_id, (int) $item['stock_dimension_id']);
        $this->assertEquals(5.0, (float) $item['qty_in_transit']);
        $this->assertEquals(4.0, (float) $item['transfer_in_transit_quantity']);
        $this->assertEquals(1.0, (float) $item['in_transit_discrepancy']);
        $this->assertEquals(3.0, (float) $item['on_hand']);
        $this->assertEquals(3.0, (float) $item['ledger_quantity']);
        $this->assertSame('in_transit', \App\Models\StockTransfer::query()->findOrFail($firstTransferId)->status);
        $this->assertSame('received', \App\Models\StockTransfer::query()->findOrFail($secondTransferId)->status);
    }
}
