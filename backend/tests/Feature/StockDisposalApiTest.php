<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\InventoryCostLayer;
use App\Models\InventoryCostLayerMovement;
use App\Models\InventoryMwaBalance;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\StockBalance;
use App\Models\StockLedger;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\StockDimensionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class StockDisposalApiTest extends TestCase
{
    use RefreshDatabase;

    private function setupDisposal(string $valuation='mwa'): array
    {
        $branch=Branch::create(['code'=>'SD-BR','name'=>'Disposal Branch']);
        $warehouse=Warehouse::create(['branch_id'=>$branch->id,'code'=>'SD-WH','name'=>'Disposal Warehouse']);
        $category=ProductCategory::create(['code'=>'SD-CAT','name'=>'Disposal Category']);
        $unit=Unit::create(['code'=>'SD-PC','name'=>'Pieces','unit_type'=>'quantity','decimal_places'=>0]);
        $product=Product::create(['public_id'=>(string)Str::uuid(),'code'=>'SD-ITEM','name'=>'Disposal Item','category_id'=>$category->id,'product_type'=>'stock','base_unit_id'=>$unit->id,'tracking_type'=>'none','valuation_method'=>$valuation,'is_stock_item'=>true,'is_purchasable'=>true,'is_sellable'=>true]);
        $seedUser=User::create(['name'=>'Dimension Seeder','email'=>'dimension-seeder@example.test','password'=>'StrongPassword!123']);
        $dimension=app(StockDimensionService::class)->getOrCreate($warehouse,(int)$product->id,null,(int)$seedUser->id);
        $balance=StockBalance::create(['stock_dimension_id'=>$dimension->id,'warehouse_id'=>$warehouse->id,'product_id'=>$product->id,'variant_id'=>null,'variant_key'=>0,'on_hand'=>'10.000000','qty_damaged'=>'4.000000']);
        if($valuation==='mwa') InventoryMwaBalance::create(['warehouse_id'=>$warehouse->id,'product_id'=>$product->id,'quantity_on_hand'=>'10.000000','inventory_value_base'=>'100.0000','average_unit_cost_base'=>'10.00000000']);
        else {
            $layer=InventoryCostLayer::create(['receipt_cost_resolution_id'=>null,'source_cost_layer_id'=>null,'goods_receipt_item_id'=>null,'stock_dimension_id'=>$dimension->id,'product_id'=>$product->id,'branch_id'=>$branch->id,'warehouse_id'=>$warehouse->id,'layer_date'=>now()->subDay(),'received_quantity'=>'10.000000','remaining_quantity'=>'10.000000','unit_cost_base'=>'5.00000000','original_total_cost_base'=>'50.0000','status'=>'open']);
        }
        $actors=[];
        foreach(['requester','inspector','approver','poster'] as $roleCode){
            $user=User::create(['name'=>ucfirst($roleCode),'email'=>$roleCode.'-stock-disposal@example.test','password'=>'StrongPassword!123']);
            $role=Role::create(['code'=>'SD_'.strtoupper($roleCode),'name'=>ucfirst($roleCode)]);
            $codes=['inventory.disposals.view'];
            if($roleCode==='requester')$codes[]='inventory.disposals.manage';
            if($roleCode==='inspector'){$codes[]='inventory.disposals.inspect';$codes[]='inventory.disposals.approve';}
            if($roleCode==='approver')$codes[]='inventory.disposals.approve';
            if($roleCode==='poster')$codes[]='inventory.disposals.post';
            foreach($codes as $code){$permission=Permission::firstOrCreate(['code'=>$code],['name'=>$code,'module'=>'inventory']);$role->permissions()->attach($permission);}
            $user->roles()->attach($role,['assigned_at'=>now()]);
            $user->warehouseAccess()->attach($warehouse->id);
            $actors[$roleCode]=$user;
        }
        return compact('branch','warehouse','product','dimension','balance','actors');
    }

    private function createDraft(array $refs,string $key='sd-flow'): array
    {
        $response=$this->actingAs($refs['actors']['requester'],'sanctum')->withHeader('Idempotency-Key',$key.'-create')
            ->postJson('/api/v1/inventory/disposals',['warehouse_id'=>$refs['warehouse']->id,'disposal_date'=>now()->toDateString(),'items'=>[[
                'stock_dimension_id'=>$refs['dimension']->id,'quantity'=>'3.000000','reason'=>'Barang rusak dan tidak dapat digunakan','evidence'=>[['name'=>'photo-001','reference'=>'evidence://photo-001']],
            ]]]);
        $response->assertCreated();
        return [(int)$response->json('data.id'),(int)$response->json('data.items.0.id')];
    }

    private function inspectAndSubmit(array $refs,int $docId,int $itemId,string $key='sd-flow'): void
    {
        $this->assertTrue($refs['actors']['inspector']->hasPermission('inventory.disposals.inspect'));
        $this->assertTrue($refs['actors']['inspector']->canAccessWarehouse((int)$refs['warehouse']->id));
        $this->actingAs($refs['actors']['inspector'],'sanctum')->withHeader('Idempotency-Key',$key.'-inspect')
            ->postJson("/api/v1/inventory/disposals/{$docId}/items/{$itemId}/inspect",['outcome'=>'damaged_scrap','notes'=>'Fisik rusak dan tidak layak dipulihkan','evidence'=>[['name'=>'inspection-photo','reference'=>'evidence://inspection-001']]])->assertOk();
        $this->actingAs($refs['actors']['requester'],'sanctum')->withHeader('Idempotency-Key',$key.'-submit')
            ->postJson("/api/v1/inventory/disposals/{$docId}/submit")->assertOk()->assertJsonPath('data.status','submitted');
    }

    public function test_mwa_stock_disposal_enforces_inspection_approval_sod_and_posts_immutable_costed_movement(): void
    {
        $refs=$this->setupDisposal('mwa');
        [$docId,$itemId]=$this->createDraft($refs);
        $this->inspectAndSubmit($refs,$docId,$itemId);
        $this->actingAs($refs['actors']['approver'],'sanctum')->withHeader('Idempotency-Key','sd-flow-approve')
            ->postJson("/api/v1/inventory/disposals/{$docId}/approve")->assertOk()->assertJsonPath('data.status','approved');
        $this->actingAs($refs['actors']['poster'],'sanctum')->withHeader('Idempotency-Key','sd-flow-post')
            ->postJson("/api/v1/inventory/disposals/{$docId}/post")->assertOk()->assertJsonPath('data.status','posted');
        $this->assertDatabaseHas('stock_balances',['stock_dimension_id'=>$refs['dimension']->id,'on_hand'=>'7.000000','qty_damaged'=>'1.000000']);
        $this->assertDatabaseHas('inventory_mwa_balances',['warehouse_id'=>$refs['warehouse']->id,'product_id'=>$refs['product']->id,'quantity_on_hand'=>'7.000000','inventory_value_base'=>'70.0000']);
        $ledger=StockLedger::query()->where('source_type','stock_disposal')->where('source_id',$docId)->firstOrFail();
        $this->assertSame('stock_disposal_out',$ledger->movement_type);
        $this->assertSame('10.000000',$ledger->unit_cost);
        $this->assertSame('30.0000',$ledger->total_cost);
        $this->assertDatabaseHas('inventory_mwa_movements',['stock_ledger_id'=>$ledger->id,'movement_type'=>'stock_disposal_out','quantity_out'=>'3.000000','total_cost_base'=>'30.0000']);
        $this->assertDatabaseHas('stock_disposal_events',['stock_disposal_id'=>$docId,'event_type'=>'posted']);
    }

    public function test_disposal_approval_rejects_inspector_and_fifo_consumes_layer_cost(): void
    {
        $refs=$this->setupDisposal('fifo');
        [$docId,$itemId]=$this->createDraft($refs,'sd-fifo');
        $this->inspectAndSubmit($refs,$docId,$itemId,'sd-fifo');
        $this->actingAs($refs['actors']['inspector'],'sanctum')->withHeader('Idempotency-Key','sd-fifo-bad-approve')
            ->postJson("/api/v1/inventory/disposals/{$docId}/approve")->assertUnprocessable()->assertJsonValidationErrors(['approver']);
        $this->actingAs($refs['actors']['approver'],'sanctum')->withHeader('Idempotency-Key','sd-fifo-approve')
            ->postJson("/api/v1/inventory/disposals/{$docId}/approve")->assertOk();
        $this->actingAs($refs['actors']['poster'],'sanctum')->withHeader('Idempotency-Key','sd-fifo-post')
            ->postJson("/api/v1/inventory/disposals/{$docId}/post")->assertOk();
        $ledger=StockLedger::query()->where('source_type','stock_disposal')->where('source_id',$docId)->firstOrFail();
        $this->assertSame('5.000000',$ledger->unit_cost);
        $this->assertSame('15.0000',$ledger->total_cost);
        $this->assertDatabaseHas('inventory_cost_layer_movements',['stock_ledger_id'=>$ledger->id,'movement_type'=>'stock_disposal_out','quantity_out'=>'3.000000','total_cost_base'=>'15.0000']);
        $this->assertDatabaseHas('inventory_cost_layers',['stock_dimension_id'=>$refs['dimension']->id,'remaining_quantity'=>'7.000000']);
    }


    public function test_draft_disposal_reserves_damaged_stock_and_cancellation_releases_reservation(): void
    {
        $refs=$this->setupDisposal('mwa');
        [$docId]=$this->createDraft($refs,'sd-reserve-one');
        $payload=['warehouse_id'=>$refs['warehouse']->id,'disposal_date'=>now()->toDateString(),'items'=>[[
            'stock_dimension_id'=>$refs['dimension']->id,'quantity'=>'2.000000','reason'=>'Damaged beyond repair','evidence'=>[['reference'=>'evidence://second']],
        ]]];
        $this->actingAs($refs['actors']['requester'],'sanctum')->withHeader('Idempotency-Key','sd-reserve-two')
            ->postJson('/api/v1/inventory/disposals',$payload)->assertUnprocessable();
        $this->actingAs($refs['actors']['requester'],'sanctum')->withHeader('Idempotency-Key','sd-reserve-cancel')
            ->postJson("/api/v1/inventory/disposals/{$docId}/cancel")->assertOk()->assertJsonPath('data.status','cancelled');
        $this->withHeader('Idempotency-Key','sd-reserve-retry')
            ->postJson('/api/v1/inventory/disposals',$payload)->assertCreated();
    }

    public function test_disposal_cannot_reserve_more_than_damaged_quantity_and_serial_is_blocked(): void
    {
        $refs=$this->setupDisposal('mwa');
        $payload=['warehouse_id'=>$refs['warehouse']->id,'disposal_date'=>now()->toDateString(),'items'=>[[
            'stock_dimension_id'=>$refs['dimension']->id,'quantity'=>'4.000001','reason'=>'Damaged beyond repair','evidence'=>[['reference'=>'evidence://x']],
        ]]];
        $this->actingAs($refs['actors']['requester'],'sanctum')->withHeader('Idempotency-Key','sd-over-key')
            ->postJson('/api/v1/inventory/disposals',$payload)->assertUnprocessable()->assertJsonValidationErrors(['items']);
        $refs['product']->update(['tracking_type'=>'serial']);
        $payload['items'][0]['quantity']='1.000000';
        $this->withHeader('Idempotency-Key','sd-serial')->postJson('/api/v1/inventory/disposals',$payload)->assertUnprocessable()->assertJsonValidationErrors(['items']);
    }
}
