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
use Tests\TestCase;

class StockOpnameApiTest extends TestCase
{
    use RefreshDatabase;

    private function setupStock(): array
    {
        $user = User::create(['name'=>'Opname Operator','email'=>'opname@example.test','password'=>'StrongPassword!123']);
        $role = Role::create(['code'=>'OPNAME_OPERATOR','name'=>'Opname Operator']);
        foreach (['inventory.stock.view','inventory.stock.manage','inventory.opname.view','inventory.opname.manage','inventory.opname.count','inventory.opname.approve','inventory.opname.post'] as $code) {
            $permission = Permission::create(['code'=>$code,'name'=>$code,'module'=>'inventory']); $role->permissions()->attach($permission);
        }
        $user->roles()->attach($role,['assigned_at'=>now()]);
        $branch = Branch::create(['code'=>'OP-BR','name'=>'Opname Branch']);
        $warehouse = Warehouse::create(['branch_id'=>$branch->id,'code'=>'OP-WH','name'=>'Opname Warehouse']);
        $category = ProductCategory::create(['code'=>'OP-CAT','name'=>'Opname Category']);
        $unit = Unit::create(['code'=>'OP-PC','name'=>'Pieces','unit_type'=>'quantity','decimal_places'=>0]);
        $product = Product::create(['public_id'=>(string)\Illuminate\Support\Str::uuid(),'code'=>'OP-ITEM','name'=>'Opname Item','category_id'=>$category->id,'product_type'=>'stock','base_unit_id'=>$unit->id,'tracking_type'=>'none','is_stock_item'=>true,'is_purchasable'=>true,'is_sellable'=>true]);
        $user->warehouseAccess()->attach($warehouse->id);
        $dimension = app(\App\Services\Inventory\StockDimensionService::class)->getOrCreate($warehouse,(int)$product->id,null,(int)$user->id);
        $balance = StockBalance::query()->create(['stock_dimension_id'=>$dimension->id,'warehouse_id'=>$warehouse->id,'product_id'=>$product->id,'variant_id'=>null,'variant_key'=>0,'on_hand'=>'10.000000']);
        $otherProduct = Product::create(['public_id'=>(string)\Illuminate\Support\Str::uuid(),'code'=>'OP-OTHER','name'=>'Other Item','category_id'=>$category->id,'product_type'=>'stock','base_unit_id'=>$unit->id,'tracking_type'=>'none','is_stock_item'=>true,'is_purchasable'=>true,'is_sellable'=>true]);
        $otherDimension = app(\App\Services\Inventory\StockDimensionService::class)->getOrCreate($warehouse,(int)$otherProduct->id,null,(int)$user->id);
        StockBalance::query()->create(['stock_dimension_id'=>$otherDimension->id,'warehouse_id'=>$warehouse->id,'product_id'=>$otherProduct->id,'variant_id'=>null,'variant_key'=>0,'on_hand'=>'4.000000']);
        return compact('user','warehouse','product','dimension','balance','otherProduct','otherDimension');
    }

    private function postPositiveVariance(array $refs, string $key, bool $mwa): array
    {
        if ($mwa) $refs['product']->update(['valuation_method' => 'mwa']);
        $this->actingAs($refs['user'], 'web')->withHeader('Idempotency-Key', $key.'-create')
            ->postJson('/api/v1/inventory/opnames', [
                'warehouse_id' => $refs['warehouse']->id, 'stock_dimension_ids' => [$refs['dimension']->id], 'count_date' => now()->toDateString(),
            ])->assertCreated();
        $opnameId = (int) \App\Models\StockOpname::query()->latest('id')->value('id');
        $itemId = (int) \App\Models\StockOpnameItem::query()->where('opname_id', $opnameId)->value('id');
        $this->withHeader('Idempotency-Key', $key.'-count')->postJson("/api/v1/inventory/opnames/{$opnameId}/items/{$itemId}/count", [
            'counted_qty' => '12.000000', 'positive_variance_unit_cost_base' => '7.5000',
            'positive_variance_source_reference' => 'PHYSICAL-COUNT-EVIDENCE-001',
        ])->assertOk()->assertJsonPath('data.variance_qty', '2.000000');
        $this->withHeader('Idempotency-Key', $key.'-submit')->postJson("/api/v1/inventory/opnames/{$opnameId}/submit")->assertOk();
        $this->withHeader('Idempotency-Key', $key.'-approve')->postJson("/api/v1/inventory/opnames/{$opnameId}/approve")->assertOk();
        $this->withHeader('Idempotency-Key', $key.'-post')->postJson("/api/v1/inventory/opnames/{$opnameId}/post")->assertOk();
        return [$opnameId, $itemId];
    }

    public function test_positive_opname_variance_requires_cost_and_source_evidence(): void
    {
        $refs = $this->setupStock();
        $this->actingAs($refs['user'], 'web')->withHeader('Idempotency-Key', 'opname-positive-missing-create')
            ->postJson('/api/v1/inventory/opnames', [
                'warehouse_id' => $refs['warehouse']->id, 'stock_dimension_ids' => [$refs['dimension']->id], 'count_date' => now()->toDateString(),
            ])->assertCreated();
        $opnameId = (int) \App\Models\StockOpname::query()->value('id');
        $itemId = (int) \App\Models\StockOpnameItem::query()->value('id');
        $this->withHeader('Idempotency-Key', 'opname-positive-missing-count')->postJson("/api/v1/inventory/opnames/{$opnameId}/items/{$itemId}/count", [
            'counted_qty' => '12.000000',
        ])->assertUnprocessable()->assertJsonValidationErrors(['positive_variance_unit_cost_base']);
        $this->assertDatabaseHas('stock_opname_items', ['id' => $itemId, 'counted_qty' => null]);
    }

    public function test_positive_fifo_opname_variance_creates_cost_layer_from_documented_cost(): void
    {
        $refs = $this->setupStock();
        [$opnameId, $itemId] = $this->postPositiveVariance($refs, 'opname-positive-fifo', false);
        $ledger = \App\Models\StockLedger::query()->where('source_type', 'stock_opname')->where('source_id', $opnameId)->firstOrFail();
        $layer = \App\Models\InventoryCostLayer::query()->whereNull('receipt_cost_resolution_id')->firstOrFail();
        $this->assertSame('7.500000', $ledger->unit_cost);
        $this->assertSame('15.0000', $ledger->total_cost);
        $this->assertSame('PHYSICAL-COUNT-EVIDENCE-001', $ledger->source_reference);
        $this->assertSame('2.000000', $layer->remaining_quantity);
        $this->assertSame('7.50000000', $layer->unit_cost_base);
        $this->assertDatabaseHas('inventory_cost_layer_movements', [
            'cost_layer_id' => $layer->id, 'stock_ledger_id' => $ledger->id,
            'movement_type' => 'stock_opname_in', 'source_line_id' => $itemId, 'total_cost_base' => '15.0000',
        ]);
    }

    public function test_positive_mwa_opname_variance_updates_average_and_records_ledger_evidence(): void
    {
        $refs = $this->setupStock();
        [$opnameId, $itemId] = $this->postPositiveVariance($refs, 'opname-positive-mwa', true);
        $ledger = \App\Models\StockLedger::query()->where('source_type', 'stock_opname')->where('source_id', $opnameId)->firstOrFail();
        $balance = \App\Models\InventoryMwaBalance::query()->where('warehouse_id', $refs['warehouse']->id)->where('product_id', $refs['product']->id)->firstOrFail();
        $this->assertSame('7.500000', $ledger->unit_cost);
        $this->assertSame('15.0000', $ledger->total_cost);
        $this->assertSame('2.000000', $balance->quantity_on_hand);
        $this->assertSame('15.0000', $balance->inventory_value_base);
        $this->assertSame('7.50000000', $balance->average_unit_cost_base);
        $this->assertDatabaseHas('inventory_mwa_movements', [
            'stock_ledger_id' => $ledger->id, 'movement_type' => 'stock_opname_in',
            'quantity_in' => '2.000000', 'source_line_id' => $itemId, 'total_cost_base' => '15.0000',
        ]);
    }

    public function test_opname_freezes_dimension_counts_and_posts_variance_to_ledger(): void
    {
        $refs=$this->setupStock();
        $this->actingAs($refs['user'],'web')->withHeader('Idempotency-Key','opname-create-0001')
            ->postJson('/api/v1/inventory/opnames',['warehouse_id'=>$refs['warehouse']->id,'stock_dimension_ids'=>[$refs['dimension']->id],'count_date'=>now()->toDateString()])
            ->assertCreated()->assertJsonPath('data.status','counting');
        $opnameId=(int)\App\Models\StockOpname::query()->value('id');
        $itemId=(int)\App\Models\StockOpnameItem::query()->value('id');

        $this->withHeader('Idempotency-Key','opname-count-0001')->postJson("/api/v1/inventory/opnames/{$opnameId}/items/{$itemId}/count",['counted_qty'=>'8.000000'])->assertOk()->assertJsonPath('data.variance_qty','-2.000000');
        $this->withHeader('Idempotency-Key','opname-block-adjust-01')->postJson('/api/v1/inventory/adjustments',['warehouse_id'=>$refs['warehouse']->id,'product_id'=>$refs['product']->id,'direction'=>'in','unit_cost_base'=>'1.25000000','source_reference'=>'TEST-COST-EVIDENCE','quantity'=>'1.000000','reason'=>'Should be blocked'])->assertUnprocessable();
        $this->withHeader('Idempotency-Key','opname-other-dimension')->postJson('/api/v1/inventory/adjustments',['warehouse_id'=>$refs['warehouse']->id,'product_id'=>$refs['otherProduct']->id,'direction'=>'in','unit_cost_base'=>'1.25000000','source_reference'=>'TEST-COST-EVIDENCE','quantity'=>'1.000000','reason'=>'Other dimension remains movable'])->assertCreated();
        $this->assertDatabaseHas('stock_balances',['stock_dimension_id'=>$refs['otherDimension']->id,'on_hand'=>'5.000000']);

        $this->withHeader('Idempotency-Key','opname-submit-0001')->postJson("/api/v1/inventory/opnames/{$opnameId}/submit")->assertOk()->assertJsonPath('data.status','submitted');
        $this->withHeader('Idempotency-Key','opname-approve-001')->postJson("/api/v1/inventory/opnames/{$opnameId}/approve")->assertOk()->assertJsonPath('data.status','approved');
        $this->withHeader('Idempotency-Key','opname-post-00001')->postJson("/api/v1/inventory/opnames/{$opnameId}/post")->assertOk()->assertJsonPath('data.status','posted');
        $this->assertDatabaseHas('stock_balances',['stock_dimension_id'=>$refs['dimension']->id,'on_hand'=>'8.000000']);
        $this->assertDatabaseHas('stock_ledger',['source_type'=>'stock_opname','source_id'=>$opnameId,'movement_type'=>'stock_opname_adjustment','quantity_delta'=>'-2.000000']);

        $this->withHeader('Idempotency-Key','opname-after-post-001')->postJson('/api/v1/inventory/adjustments',['warehouse_id'=>$refs['warehouse']->id,'product_id'=>$refs['product']->id,'direction'=>'in','unit_cost_base'=>'1.25000000','source_reference'=>'TEST-COST-EVIDENCE','quantity'=>'1.000000','reason'=>'After posted'])->assertCreated();
        $this->assertDatabaseHas('stock_balances',['stock_dimension_id'=>$refs['dimension']->id,'on_hand'=>'9.000000']);
    }
}

