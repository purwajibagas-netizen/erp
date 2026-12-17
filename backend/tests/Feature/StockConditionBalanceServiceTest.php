<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\StockBalance;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\StockConditionBalanceService;
use App\Services\Inventory\StockDimensionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StockConditionBalanceServiceTest extends TestCase
{
    use RefreshDatabase;

    private function stockBalance(string $onHand='10.000000',string $quarantine='2.000000',string $damaged='1.000000'): array
    {
        $branch=Branch::create(['code'=>'SC-BR','name'=>'Condition Branch']);
        $warehouse=Warehouse::create(['branch_id'=>$branch->id,'code'=>'SC-WH','name'=>'Condition Warehouse']);
        $category=ProductCategory::create(['code'=>'SC-CAT','name'=>'Condition Category']);
        $unit=Unit::create(['code'=>'SC-PC','name'=>'Pieces','unit_type'=>'quantity','decimal_places'=>0]);
        $product=Product::create(['public_id'=>(string)Str::uuid(),'code'=>'SC-ITEM','name'=>'Condition Item','category_id'=>$category->id,'product_type'=>'stock','base_unit_id'=>$unit->id,'tracking_type'=>'none','valuation_method'=>'mwa','is_stock_item'=>true,'is_purchasable'=>true,'is_sellable'=>true]);
        $actor=User::create(['name'=>'Condition Actor','email'=>'condition-actor@example.test','password'=>'StrongPassword!123']);
        $dimension=app(StockDimensionService::class)->getOrCreate($warehouse,(int)$product->id,null,(int)$actor->id);
        $balance=StockBalance::create(['stock_dimension_id'=>$dimension->id,'warehouse_id'=>$warehouse->id,'product_id'=>$product->id,'variant_id'=>null,'variant_key'=>0,'on_hand'=>$onHand,'qty_quarantine'=>$quarantine,'qty_damaged'=>$damaged]);
        return compact('branch','warehouse','product','actor','dimension','balance');
    }

    public function test_legacy_condition_quantities_are_normalized_and_quarantine_release_is_audited_without_changing_on_hand(): void
    {
        $refs=$this->stockBalance();
        $service=app(StockConditionBalanceService::class);
        $quantities = $service->quantities((int) $refs['dimension']->id);
        $this->assertSame('7.000000', $quantities['available']);
        $this->assertSame('1.000000', $quantities['damaged']);
        $this->assertSame('2.000000', $quantities['quarantine']);

        $movement=$service->reclassify((int)$refs['dimension']->id,'quarantine','available','1.000000','quarantine_release',42,7,(int)$refs['actor']->id,['inspection'=>'passed']);

        $this->assertSame('quarantine_release',$movement->source_type);
        $this->assertSame('quarantine',$movement->from_condition);
        $this->assertSame('available',$movement->to_condition);
        $this->assertSame('8.000000',$service->quantities((int)$refs['dimension']->id)['available']);
        $this->assertSame('1.000000',$service->quantities((int)$refs['dimension']->id)['quarantine']);
        $this->assertSame('10.000000',(string)$refs['balance']->fresh()->on_hand);
        $this->assertSame('1.000000',(string)$refs['balance']->fresh()->qty_quarantine);
        $this->assertSame('1.000000',(string)$refs['balance']->fresh()->qty_damaged);
        $this->assertSame('8.000000',$refs['balance']->fresh()->available_quantity);
        $this->expectException(\LogicException::class);
        $movement->update(['metadata'=>['tampered'=>true]]);
    }

    public function test_condition_reclassification_rejects_insufficient_source_quantity(): void
    {
        $refs=$this->stockBalance();
        $this->expectException(ValidationException::class);
        app(StockConditionBalanceService::class)->reclassify(
            (int)$refs['dimension']->id,'quarantine','available','2.000001',
            'quarantine_release',43,8,(int)$refs['actor']->id
        );
    }


    public function test_condition_reclassification_fails_closed_when_legacy_writer_diverges_from_subledger(): void
    {
        $refs=$this->stockBalance();
        $service=app(StockConditionBalanceService::class);
        $service->quantities((int)$refs['dimension']->id);
        $refs['balance']->increment('qty_quarantine','1.000000');

        $this->expectException(\LogicException::class);
        $service->reclassify((int)$refs['dimension']->id,'quarantine','available','1.000000','quarantine_release',44,9,(int)$refs['actor']->id);
    }


    public function test_physical_receipt_and_issue_update_condition_balance_and_on_hand_atomically(): void
    {
        $refs=$this->stockBalance();
        $service=app(StockConditionBalanceService::class);

        $inbound=$service->increaseOnHand((int)$refs['dimension']->id,'2.000000','available','goods_receipt',55,12,(int)$refs['actor']->id);
        $this->assertSame('goods_receipt',$inbound->source_type);
        $this->assertSame('12.000000',(string)$refs['balance']->fresh()->on_hand);
        $this->assertSame('9.000000',$service->quantities((int)$refs['dimension']->id)['available']);

        $outbound=$service->decreaseOnHand((int)$refs['dimension']->id,'3.000000','available','delivery_order',56,13,(int)$refs['actor']->id);
        $this->assertSame('delivery_order',$outbound->source_type);
        $this->assertSame('9.000000',(string)$refs['balance']->fresh()->on_hand);
        $this->assertSame('6.000000',$service->quantities((int)$refs['dimension']->id)['available']);
    }

    public function test_available_issue_cannot_consume_active_reservations(): void
    {
        $refs=$this->stockBalance();
        $refs['balance']->update(['reserved_quantity'=>'2.000000']);
        $service=app(StockConditionBalanceService::class);
        $this->expectException(ValidationException::class);
        $service->decreaseOnHand((int)$refs['dimension']->id,'6.000000','available','inventory_adjustment',57,null,(int)$refs['actor']->id,[],true);
    }

    public function test_legacy_negative_available_balance_fails_closed(): void
    {
        $refs=$this->stockBalance('2.000000','2.000000','1.000000');
        $this->expectException(ValidationException::class);
        app(StockConditionBalanceService::class)->quantities((int)$refs['dimension']->id);
    }
}
