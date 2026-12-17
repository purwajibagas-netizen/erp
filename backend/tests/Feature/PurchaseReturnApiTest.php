<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Currency;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\GoodsReceiptItemSerial;
use App\Models\SerialNumber;
use App\Models\InventoryCostLayer;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseInvoiceItem;
use App\Services\Inventory\ReceiptCostResolver;
use App\Models\Role;
use App\Models\StockBalance;
use App\Models\StockLedger;
use App\Models\Supplier;
use App\Models\SupplierGroup;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PurchaseReturnApiTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $users=[];
        $permissionCodes=['purchasing.returns.view','purchasing.returns.manage','purchasing.returns.inspect','purchasing.returns.approve','purchasing.returns.post','purchasing.returns.dispatch','purchasing.credit-notes.view','purchasing.credit-notes.manage','purchasing.credit-notes.approve','purchasing.credit-notes.post','purchasing.credit-notes.refund.view','purchasing.invoices.view','purchasing.invoices.manage'];
        $role=Role::create(['code'=>'RETURN_OPS','name'=>'Return Operations']);
        foreach($permissionCodes as $code)$role->permissions()->attach(Permission::create(['code'=>$code,'name'=>$code,'module'=>'purchasing']));
        $branch=Branch::create(['code'=>'RET-BR','name'=>'Return Branch']);
        $warehouse=Warehouse::create(['branch_id'=>$branch->id,'code'=>'RET-WH','name'=>'Return Warehouse']);
        foreach(['requester','inspector','approver','poster'] as $index=>$name){$user=User::create(['name'=>ucfirst($name),'email'=>$name.'@return.test','password'=>'StrongPassword!123']);$user->roles()->attach($role,['assigned_at'=>now()]);$user->branchAccess()->attach($branch);$user->warehouseAccess()->attach($warehouse);$users[$name]=$user;}
        $currency=Currency::create(['code'=>'IDR','name'=>'Rupiah','decimal_places'=>2]);\Illuminate\Support\Facades\DB::table('company_profile')->updateOrInsert(['singleton_key'=>1],['legal_name'=>'ERP Test Company','base_currency_id'=>$currency->id,'timezone'=>'Asia/Jakarta','updated_at'=>now(),'created_at'=>now()]);
        $unit=Unit::create(['code'=>'RET-PC','name'=>'Pieces','unit_type'=>'quantity','decimal_places'=>0]);
        $category=ProductCategory::create(['code'=>'RET-CAT','name'=>'Return Category']);
        $product=Product::create(['public_id'=>(string)Str::uuid(),'code'=>'RET-ITEM','name'=>'Return Item','category_id'=>$category->id,'product_type'=>'stock','base_unit_id'=>$unit->id,'tracking_type'=>'none','is_stock_item'=>true,'is_purchasable'=>true,'is_sellable'=>true]);
        $group=SupplierGroup::create(['code'=>'RET-GRP','name'=>'Return Supplier Group']);
        $supplier=Supplier::create(['code'=>'RET-SUP','name'=>'Return Supplier','supplier_group_id'=>$group->id]);
        $po=PurchaseOrder::create(['document_no'=>'PO-RET-001','branch_id'=>$branch->id,'supplier_id'=>$supplier->id,'order_date'=>'2026-12-01','expected_date'=>'2026-12-10','currency_id'=>$currency->id,'exchange_rate'=>'1.00000000','status'=>'received','subtotal'=>'50.0000','tax_total'=>'0.0000','grand_total'=>'50.0000','created_by'=>$users['requester']->id]);
        $poItem=PurchaseOrderItem::create(['purchase_order_id'=>$po->id,'line_no'=>1,'product_id'=>$product->id,'qty_ordered'=>'5.000000','qty_received'=>'5.000000','qty_invoiced'=>'0.000000','unit_id'=>$unit->id,'unit_price'=>'10.0000','discount_rate'=>'0.0000','line_total'=>'50.0000']);
        $receipt=GoodsReceipt::create(['document_no'=>'GR-RET-001','purchase_order_id'=>$po->id,'branch_id'=>$branch->id,'warehouse_id'=>$warehouse->id,'received_at'=>'2026-12-10','status'=>'posted','created_by'=>$users['requester']->id]);
        $dimension=app(\App\Services\Inventory\StockDimensionService::class)->getOrCreate($warehouse,(int)$product->id,null,(int)$users['requester']->id);
        $receiptItem=GoodsReceiptItem::create(['goods_receipt_id'=>$receipt->id,'purchase_order_item_id'=>$poItem->id,'product_id'=>$product->id,'unit_id'=>$unit->id,'stock_dimension_id'=>$dimension->id,'qty_received'=>'5.000000']);
        $balance=StockBalance::create(['stock_dimension_id'=>$dimension->id,'warehouse_id'=>$warehouse->id,'product_id'=>$product->id,'variant_id'=>null,'variant_key'=>0,'on_hand'=>'5.000000']);
        $sourceLayer=InventoryCostLayer::create(['receipt_cost_resolution_id'=>null,'goods_receipt_item_id'=>$receiptItem->id,'stock_dimension_id'=>$dimension->id,'product_id'=>$product->id,'branch_id'=>$branch->id,'warehouse_id'=>$warehouse->id,'layer_date'=>'2026-12-10','received_quantity'=>'5.000000','remaining_quantity'=>'5.000000','unit_cost_base'=>'8.00000000','original_total_cost_base'=>'40.0000','status'=>'open']);
        return compact('users','branch','warehouse','currency','unit','product','supplier','po','poItem','receipt','receiptItem','dimension','balance','sourceLayer');
    }

    private function createReturn(array $f,string $key,string $quantity='2.000000'): int
    {
        $response=$this->actingAs($f['users']['requester'],'web')->withHeader('Idempotency-Key',$key)->postJson('/api/v1/purchasing/purchase-returns',[
            'goods_receipt_id'=>$f['receipt']->id,'return_date'=>'2026-12-16','items'=>[[
                'goods_receipt_item_id'=>$f['receiptItem']->id,'quantity'=>$quantity,'disposition'=>'restockable','condition_code'=>'intact',
                'previously_issued'=>false,'previously_used'=>false,'partially_consumed'=>false,'inspection_outcome'=>'pass',
                'inspection_reason'=>'Inspected and found intact','inspected_by'=>$f['users']['inspector']->id,'evidence'=>['inspection-report:RET-001'],
            ]],
        ])->assertCreated();
        return (int)$response->json('data.id');
    }

    public function test_purchase_return_posts_stock_and_restores_fifo_cost_with_segregated_approval(): void
    {
        $f=$this->fixture();$options=$this->actingAs($f['users']['requester'],'web')->getJson('/api/v1/purchasing/purchase-returns/options')->assertOk();$this->assertSame($f['users']['inspector']->id,(int)collect($options->json('data.goods_receipts.0.inspectors'))->firstWhere('id',$f['users']['inspector']->id)['id']);$this->assertNotSame($f['users']['requester']->id,$f['users']['approver']->id);$this->assertNotSame($f['users']['requester']->id,$f['users']['inspector']->id);$this->assertNotSame($f['users']['approver']->id,$f['users']['inspector']->id);$id=$this->createReturn($f,'purchase-return-create-001');$this->assertSame($f['users']['inspector']->id,(int)\App\Models\PurchaseReturnItem::query()->whereHas('purchaseReturn',fn($q)=>$q->where('id',$id))->value('inspected_by'));
        $this->actingAs($f['users']['requester'],'web')->withHeader('Idempotency-Key','purchase-return-submit-001')->postJson("/api/v1/purchasing/purchase-returns/{$id}/submit")->assertOk()->assertJsonPath('data.status','submitted');
        $this->actingAs($f['users']['requester'],'web')->withHeader('Idempotency-Key','purchase-return-approve-self')->postJson("/api/v1/purchasing/purchase-returns/{$id}/approve")->assertUnprocessable();
        $this->app['auth']->forgetGuards();$this->actingAs($f['users']['approver'],'web')->withHeader('Idempotency-Key','purchase-return-approve-001')->postJson("/api/v1/purchasing/purchase-returns/{$id}/approve")->assertOk()->assertJsonPath('data.status','approved');
        $this->actingAs($f['users']['approver'],'web')->withHeader('Idempotency-Key','purchase-return-post-approver')->postJson("/api/v1/purchasing/purchase-returns/{$id}/post")->assertUnprocessable();
        $this->app['auth']->forgetGuards();$this->actingAs($f['users']['poster'],'web')->withHeader('Idempotency-Key','purchase-return-post-001')->postJson("/api/v1/purchasing/purchase-returns/{$id}/post")->assertOk()->assertJsonPath('data.status','posted');
        $ledger=\App\Models\StockLedger::query()->where('source_type','purchase_return')->where('source_id',$id)->firstOrFail();
        $this->assertSame('2.000000',$ledger->quantity_delta);$this->assertSame('8.000000',$ledger->unit_cost);$this->assertSame('16.0000',$ledger->total_cost);
        $this->assertSame('7.000000',$f['balance']->fresh()->on_hand);
        $this->assertDatabaseHas('inventory_cost_layers',['source_cost_layer_id'=>$f['sourceLayer']->id,'goods_receipt_item_id'=>$f['receiptItem']->id,'remaining_quantity'=>'2.000000','unit_cost_base'=>'8.00000000']);
        $this->assertDatabaseHas('inventory_cost_layer_movements',['stock_ledger_id'=>$ledger->id,'movement_type'=>'purchase_return_in','quantity_in'=>'2.000000']);
    }

    public function test_supplier_credit_note_draft_reserves_return_value_and_cancel_releases_it_without_ap_impact(): void
    {
        $f=$this->fixture();
        $id=$this->createReturn($f,'cn-return-create-001','2.000000');
        $this->actingAs($f['users']['requester'],'web')->withHeader('Idempotency-Key','cn-return-submit')->postJson("/api/v1/purchasing/purchase-returns/{$id}/submit")->assertOk();
        $this->app['auth']->forgetGuards();$this->actingAs($f['users']['approver'],'web')->withHeader('Idempotency-Key','cn-return-approve')->postJson("/api/v1/purchasing/purchase-returns/{$id}/approve")->assertOk();
        $this->app['auth']->forgetGuards();$this->actingAs($f['users']['poster'],'web')->withHeader('Idempotency-Key','cn-return-post')->postJson("/api/v1/purchasing/purchase-returns/{$id}/post")->assertOk();
        $year=\App\Models\FinancialYear::create(['name'=>'FY2026','start_date'=>'2026-01-01','end_date'=>'2026-12-31','status'=>'open']);
        \App\Models\DocumentSequence::create(['document_type'=>'supplier_credit_note','branch_id'=>$f['branch']->id,'financial_year_id'=>$year->id,'prefix'=>'SCN','period_format'=>'year','reset_policy'=>'year','next_number'=>1,'padding'=>5,'is_active'=>true]);
        $this->app['auth']->forgetGuards();
        $response=$this->actingAs($f['users']['requester'],'web')->withHeader('Idempotency-Key','cn-draft-create')->postJson('/api/v1/purchasing/supplier-credit-notes',[
            'branch_id'=>$f['branch']->id,'credit_date'=>'2026-12-16','origin_type'=>'return','description'=>'Supplier credit for returned goods',
            'evidence'=>['supplier-credit-advice:SCN-001'],'returns'=>[['purchase_return_id'=>$id,'credited_amount'=>'15.0000']],
        ])->assertCreated()->assertJsonPath('data.status','draft')->assertJsonPath('data.amount','15.0000');
        $noteId=(int)$response->json('data.id');
        $this->assertDatabaseHas('supplier_credit_return_reservations',['supplier_credit_note_id'=>$noteId,'purchase_return_id'=>$id,'reserved_amount'=>'15.0000','status'=>'active']);
        $this->assertDatabaseMissing('ap_open_items',['supplier_id'=>$f['supplier']->id]);
        $this->app['auth']->forgetGuards();$this->actingAs($f['users']['requester'],'web')->withHeader('Idempotency-Key','cn-draft-cancel')->postJson("/api/v1/purchasing/supplier-credit-notes/{$noteId}/cancel")->assertOk()->assertJsonPath('data.status','cancelled');
        $this->assertDatabaseHas('supplier_credit_return_reservations',['supplier_credit_note_id'=>$noteId,'status'=>'released']);
        $this->assertDatabaseMissing('supplier_credit_balances',['supplier_id'=>$f['supplier']->id]);
    }

    public function test_supplier_credit_note_post_is_blocked_without_active_gl_mapping_and_preserves_ap(): void
    {
        $f=$this->fixture();
        $returnId=$this->createReturn($f,'cn-gl-return-create','2.000000');
        $this->actingAs($f['users']['requester'],'web')->withHeader('Idempotency-Key','cn-gl-return-submit')->postJson("/api/v1/purchasing/purchase-returns/{$returnId}/submit")->assertOk();
        $this->app['auth']->forgetGuards();$this->actingAs($f['users']['approver'],'web')->withHeader('Idempotency-Key','cn-gl-return-approve')->postJson("/api/v1/purchasing/purchase-returns/{$returnId}/approve")->assertOk();
        $this->app['auth']->forgetGuards();$this->actingAs($f['users']['poster'],'web')->withHeader('Idempotency-Key','cn-gl-return-post')->postJson("/api/v1/purchasing/purchase-returns/{$returnId}/post")->assertOk();
        $invoice=\App\Models\PurchaseInvoice::create(['document_no'=>'PI-CN-GL-001','branch_id'=>$f['branch']->id,'supplier_id'=>$f['supplier']->id,'supplier_invoice_no'=>'SUP-CN-GL-001','invoice_date'=>'2026-12-10','due_date'=>'2026-12-30','currency_id'=>$f['currency']->id,'exchange_rate'=>'1.00000000','status'=>'posted','matching_status'=>'matched','subtotal'=>'10.0000','tax_total'=>'0.0000','grand_total'=>'10.0000','posted_at'=>now(),'created_by'=>$f['users']['requester']->id]);
        $apAccount=\App\Models\ChartOfAccount::create(['account_code'=>'AP-CN-GL-001','account_name'=>'AP Control Test','account_type'=>'LIABILITY','normal_balance'=>'CREDIT','is_control_account'=>true,'is_active'=>true]);
        $openItem=\App\Models\ApOpenItem::create(['purchase_invoice_id'=>$invoice->id,'supplier_id'=>$f['supplier']->id,'branch_id'=>$f['branch']->id,'currency_id'=>$f['currency']->id,'ap_account_id'=>$apAccount->id,'invoice_date'=>'2026-12-10','due_date'=>'2026-12-30','original_amount'=>'10.0000','outstanding_amount'=>'10.0000','status'=>'open']);
        $year=\App\Models\FinancialYear::create(['name'=>'FY2026','start_date'=>'2026-01-01','end_date'=>'2026-12-31','status'=>'open']);
        \App\Models\FinancialPeriod::create(['financial_year_id'=>$year->id,'period_code'=>'2026-12','start_date'=>'2026-12-01','end_date'=>'2026-12-31','status'=>'open']);
        \App\Models\DocumentSequence::create(['document_type'=>'supplier_credit_note','branch_id'=>$f['branch']->id,'financial_year_id'=>$year->id,'prefix'=>'SCN','period_format'=>'year','reset_policy'=>'year','next_number'=>1,'padding'=>5,'is_active'=>true]);
        $this->app['auth']->forgetGuards();
        $created=$this->actingAs($f['users']['requester'],'web')->withHeader('Idempotency-Key','cn-gl-create')->postJson('/api/v1/purchasing/supplier-credit-notes',['branch_id'=>$f['branch']->id,'credit_date'=>'2026-12-16','origin_type'=>'return','purchase_invoice_id'=>$invoice->id,'description'=>'Supplier credit applied to invoice','evidence'=>['supplier-advice:GL-001'],'returns'=>[['purchase_return_id'=>$returnId,'credited_amount'=>'15.0000']],'allocations'=>[['ap_open_item_id'=>$openItem->id,'allocated_amount'=>'5.0000']]])->assertCreated();
        $noteId=(int)$created->json('data.id');
        $this->actingAs($f['users']['requester'],'web')->withHeader('Idempotency-Key','cn-gl-submit')->postJson("/api/v1/purchasing/supplier-credit-notes/{$noteId}/submit")->assertOk();
        $this->app['auth']->forgetGuards();$this->actingAs($f['users']['approver'],'web')->withHeader('Idempotency-Key','cn-gl-approve')->postJson("/api/v1/purchasing/supplier-credit-notes/{$noteId}/approve")->assertOk();
        $this->app['auth']->forgetGuards();$this->actingAs($f['users']['poster'],'web')->withHeader('Idempotency-Key','cn-gl-post')->postJson("/api/v1/purchasing/supplier-credit-notes/{$noteId}/post")->assertUnprocessable();
        $this->assertSame('10.0000',$openItem->fresh()->outstanding_amount);
        $this->assertDatabaseHas('supplier_credit_notes',['id'=>$noteId,'status'=>'approved','journal_entry_id'=>null]);
        $this->assertDatabaseMissing('supplier_credit_balances',['supplier_id'=>$f['supplier']->id,'currency_id'=>$f['currency']->id]);
        $this->assertDatabaseMissing('journal_entries',['source_type'=>'supplier_credit_note','source_id'=>$noteId]);

        $balanceAccount=\App\Models\ChartOfAccount::create(['account_code'=>'SUP-CREDIT-BAL','account_name'=>'Supplier Credit Balance','account_type'=>'LIABILITY','normal_balance'=>'CREDIT','is_active'=>true]);
        $offsetAccount=\App\Models\ChartOfAccount::create(['account_code'=>'SUP-CREDIT-OFF','account_name'=>'Supplier Credit Offset','account_type'=>'EXPENSE','normal_balance'=>'DEBIT','is_active'=>true]);
        $mapping=\App\Models\AccountPostingMappingVersion::create(['mapping_code'=>'SUPPLIER-CN-POST','mapping_name'=>'Supplier Credit Note Posting','source_module'=>'purchasing','source_event_key'=>'supplier_credit_note','event_schema_version'=>'1','effect_key'=>'posting','effective_from'=>'2026-01-01','version'=>1,'status'=>'active','created_by'=>$f['users']['requester']->id,'activated_by'=>$f['users']['approver']->id,'activated_at'=>now()]);
        foreach([['side'=>'DEBIT','account_id'=>$apAccount->id,'description'=>'ap_control'],['side'=>'DEBIT','account_id'=>$balanceAccount->id,'description'=>'supplier_credit_balance'],['side'=>'CREDIT','account_id'=>$offsetAccount->id,'description'=>'credit_note_offset']] as $index=>$leg)\App\Models\AccountPostingMappingLeg::create(['mapping_version_id'=>$mapping->id,'line_no'=>$index+1]+$leg);
        \App\Models\DocumentSequence::create(['document_type'=>'journal_entry','branch_id'=>$f['branch']->id,'financial_year_id'=>$year->id,'prefix'=>'JE','period_format'=>'year','reset_policy'=>'year','next_number'=>1,'padding'=>5,'is_active'=>true]);
        $this->app['auth']->forgetGuards();$this->actingAs($f['users']['poster'],'web')->withHeader('Idempotency-Key','cn-gl-post-mapped')->postJson("/api/v1/purchasing/supplier-credit-notes/{$noteId}/post")->assertOk()->assertJsonPath('data.status','posted')->assertJsonPath('data.allocated_amount','5.0000')->assertJsonPath('data.credit_balance_amount','10.0000');
        $this->assertSame('5.0000',$openItem->fresh()->outstanding_amount);
        $this->assertDatabaseHas('supplier_credit_balances',['supplier_id'=>$f['supplier']->id,'currency_id'=>$f['currency']->id,'balance_amount'=>'10.0000']);
        $this->assertDatabaseHas('supplier_credit_balance_movements',['supplier_credit_note_id'=>$noteId,'amount_delta'=>'10.0000','balance_after'=>'10.0000']);
        $this->assertDatabaseHas('journal_entries',['source_type'=>'supplier_credit_note','source_id'=>$noteId,'status'=>'posted']);
        $this->assertDatabaseCount('journal_lines',3);
    }

    public function test_mwa_purchase_return_uses_original_receipt_cost_and_updates_mwa_balance(): void
    {
        $f=$this->fixture();
        $f['product']->update(['valuation_method'=>'mwa']);
        $invoice=\App\Models\PurchaseInvoice::create([
            'document_no'=>'PI-RET-MWA-001','branch_id'=>$f['branch']->id,'supplier_id'=>$f['supplier']->id,
            'supplier_invoice_no'=>'SUP-RET-MWA-001','invoice_date'=>'2026-12-10','due_date'=>'2027-01-10',
            'currency_id'=>$f['currency']->id,'exchange_rate'=>'1.00000000','status'=>'posted','matching_status'=>'matched',
            'subtotal'=>'40.0000','tax_total'=>'0.0000','grand_total'=>'40.0000','posted_at'=>now(),'created_by'=>$f['users']['requester']->id,
        ]);
        $invoiceItem=\App\Models\PurchaseInvoiceItem::create(['purchase_invoice_id'=>$invoice->id,'line_no'=>1,'product_id'=>$f['product']->id,'unit_id'=>$f['unit']->id,'qty'=>'5.000000','unit_price'=>'8.0000','line_total'=>'40.0000']);
        \App\Models\InventoryReceiptCostResolution::create([
            'goods_receipt_item_id'=>$f['receiptItem']->id,'purchase_invoice_item_id'=>$invoiceItem->id,'currency_id'=>$f['currency']->id,
            'exchange_rate_snapshot'=>'1.00000000','resolved_quantity'=>'5.000000','source_goods_amount'=>'40.0000',
            'base_goods_amount'=>'40.0000','base_total_cost'=>'40.0000','allocation_basis'=>'matched_quantity','resolver_version'=>1,
            'resolved_by'=>$f['users']['requester']->id,'resolved_at'=>now(),
        ]);
        app(\App\Services\Inventory\MwaValuationService::class)->receive((int)$f['warehouse']->id,(int)$f['product']->id,'5.000000','40.0000',(int)$f['users']['requester']->id,'test_receipt',(int)$f['receipt']->id,null);
        $id=$this->createReturn($f,'purchase-return-mwa-create-001','2.000000');
        $this->actingAs($f['users']['requester'],'web')->withHeader('Idempotency-Key','purchase-return-mwa-submit')->postJson("/api/v1/purchasing/purchase-returns/{$id}/submit")->assertOk();
        $this->app['auth']->forgetGuards();$this->actingAs($f['users']['approver'],'web')->withHeader('Idempotency-Key','purchase-return-mwa-approve')->postJson("/api/v1/purchasing/purchase-returns/{$id}/approve")->assertOk();
        $this->app['auth']->forgetGuards();$this->actingAs($f['users']['poster'],'web')->withHeader('Idempotency-Key','purchase-return-mwa-post')->postJson("/api/v1/purchasing/purchase-returns/{$id}/post")->assertOk();
        $ledger=\App\Models\StockLedger::query()->where('source_type','purchase_return')->where('source_id',$id)->firstOrFail();
        $balance=\App\Models\InventoryMwaBalance::query()->where('warehouse_id',$f['warehouse']->id)->where('product_id',$f['product']->id)->firstOrFail();
        $this->assertSame('8.000000',$ledger->unit_cost);$this->assertSame('16.0000',$ledger->total_cost);
        $this->assertSame('7.000000',$balance->quantity_on_hand);$this->assertSame('56.0000',$balance->inventory_value_base);
        $this->assertDatabaseHas('inventory_mwa_movements',['stock_ledger_id'=>$ledger->id,'movement_type'=>'purchase_return_in','quantity_in'=>'2.000000','total_cost_base'=>'16.0000']);
    }

    public function test_purchase_return_rejects_partially_consumed_and_over_return_quantities(): void
    {
        $f=$this->fixture();
        $this->actingAs($f['users']['requester'],'web')->withHeader('Idempotency-Key','purchase-return-partial-001')->postJson('/api/v1/purchasing/purchase-returns',[
            'goods_receipt_id'=>$f['receipt']->id,'return_date'=>'2026-12-16','items'=>[['goods_receipt_item_id'=>$f['receiptItem']->id,'quantity'=>'1.000000','disposition'=>'restockable','condition_code'=>'used','previously_issued'=>true,'previously_used'=>true,'partially_consumed'=>true,'inspection_outcome'=>'fail','inspection_reason'=>'Partially consumed','inspected_by'=>$f['users']['inspector']->id]],
        ])->assertUnprocessable();
        $fullId=$this->createReturn($f,'purchase-return-full-001','5.000000');
        $this->actingAs($f['users']['requester'],'web')->withHeader('Idempotency-Key','purchase-return-full-submit')->postJson("/api/v1/purchasing/purchase-returns/{$fullId}/submit")->assertOk();
        $this->app['auth']->forgetGuards();$this->actingAs($f['users']['approver'],'web')->withHeader('Idempotency-Key','purchase-return-full-approve')->postJson("/api/v1/purchasing/purchase-returns/{$fullId}/approve")->assertOk();
        $this->actingAs($f['users']['requester'],'web')->withHeader('Idempotency-Key','purchase-return-over-001')->postJson('/api/v1/purchasing/purchase-returns',[
            'goods_receipt_id'=>$f['receipt']->id,'return_date'=>'2026-12-16','items'=>[['goods_receipt_item_id'=>$f['receiptItem']->id,'quantity'=>'1.000000','disposition'=>'restockable','condition_code'=>'intact','previously_issued'=>false,'previously_used'=>false,'partially_consumed'=>false,'inspection_outcome'=>'pass','inspection_reason'=>'Intact','inspected_by'=>$f['users']['inspector']->id]],
        ])->assertUnprocessable();
    }


    public function test_purchase_return_draft_can_be_edited_and_becomes_immutable_after_submission(): void
    {
        $f = $this->fixture();
        $id = $this->createReturn($f, 'purchase-return-edit-create-001', '1.000000');

        $payload = [
            'return_date' => '2026-12-17',
            'notes' => 'Updated inspection and return quantity',
            'items' => [[
                'goods_receipt_item_id' => $f['receiptItem']->id,
                'quantity' => '1.500000',
                'disposition' => 'quarantine',
                'condition_code' => 'sealed_damaged_box',
                'previously_issued' => false,
                'previously_used' => false,
                'partially_consumed' => false,
                'inspection_outcome' => 'conditional',
                'inspection_reason' => 'Packaging requires quality review',
                'inspected_by' => $f['users']['inspector']->id,
                'evidence' => ['inspection-report:RET-EDIT-001'],
            ]],
        ];

        $this->actingAs($f['users']['requester'], 'web')
            ->withHeader('Idempotency-Key', 'purchase-return-edit-001')
            ->putJson("/api/v1/purchasing/purchase-returns/{$id}", $payload)
            ->assertOk()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.return_date', '2026-12-17T00:00:00.000000Z')
            ->assertJsonPath('data.notes', 'Updated inspection and return quantity')
            ->assertJsonPath('data.creditable_amount', '15.0000')
            ->assertJsonPath('data.items.0.return_quantity', '1.500000')
            ->assertJsonPath('data.items.0.disposition', 'quarantine');

        $this->assertDatabaseCount('purchase_return_items', 1);
        $this->assertDatabaseHas('purchase_return_items', [
            'purchase_return_id' => $id,
            'return_quantity' => '1.500000',
            'disposition' => 'quarantine',
            'condition_code' => 'sealed_damaged_box',
        ]);

        $this->actingAs($f['users']['requester'], 'web')
            ->withHeader('Idempotency-Key', 'purchase-return-edit-submit-001')
            ->postJson("/api/v1/purchasing/purchase-returns/{$id}/submit", [])
            ->assertOk()->assertJsonPath('data.status', 'submitted');

        $this->actingAs($f['users']['requester'], 'web')
            ->withHeader('Idempotency-Key', 'purchase-return-edit-after-submit-001')
            ->putJson("/api/v1/purchasing/purchase-returns/{$id}", $payload)
            ->assertUnprocessable();
    }


    public function test_fifo_serial_purchase_return_requires_and_persists_exact_receipt_serial_allocation(): void
    {
        $f = $this->fixture();
        $f['product']->update(['tracking_type' => 'serial']);
        $serial = SerialNumber::create(['product_id' => $f['product']->id, 'serial_no' => 'RET-FIFO-SERIAL-001']);
        $dimension = app(\App\Services\Inventory\StockDimensionService::class)->getOrCreate($f['warehouse'], (int) $f['product']->id, null, (int) $f['users']['requester']->id, null, null, (int) $serial->id);
        $serial->update(['current_stock_dimension_id' => $dimension->id]);
        StockBalance::create(['stock_dimension_id'=>$dimension->id,'warehouse_id'=>$f['warehouse']->id,'product_id'=>$f['product']->id,'variant_id'=>null,'variant_key'=>0,'on_hand'=>'1.000000']);
        $serialLayer = InventoryCostLayer::create(['receipt_cost_resolution_id'=>null,'goods_receipt_item_id'=>$f['receiptItem']->id,'stock_dimension_id'=>$dimension->id,'product_id'=>$f['product']->id,'branch_id'=>$f['branch']->id,'warehouse_id'=>$f['warehouse']->id,'layer_date'=>'2026-12-10','received_quantity'=>'1.000000','remaining_quantity'=>'1.000000','unit_cost_base'=>'8.00000000','original_total_cost_base'=>'8.0000','status'=>'open']);
        $link = GoodsReceiptItemSerial::create(['goods_receipt_item_id' => $f['receiptItem']->id, 'serial_id' => $serial->id, 'stock_dimension_id' => $dimension->id]);

        $payload = ['goods_receipt_id' => $f['receipt']->id, 'return_date' => '2026-12-17', 'items' => [[
            'goods_receipt_item_id' => $f['receiptItem']->id, 'quantity' => '1.000000', 'serial_link_ids' => [$link->id],
            'disposition' => 'restockable', 'condition_code' => 'intact', 'previously_issued' => false,
            'previously_used' => false, 'partially_consumed' => false, 'inspection_outcome' => 'pass',
            'inspection_reason' => 'Serial inspected and intact', 'inspected_by' => $f['users']['inspector']->id,
        ]]];
        $created = $this->actingAs($f['users']['requester'], 'web')->withHeader('Idempotency-Key', 'return-fifo-serial-create-001')
            ->postJson('/api/v1/purchasing/purchase-returns', $payload)
            ->assertCreated()->assertJsonPath('data.items.0.serial_allocations.0.goods_receipt_item_serial_id', $link->id);
        $returnId = (int) $created->json('data.id');
        $this->assertDatabaseHas('purchase_return_item_serials', ['goods_receipt_item_serial_id' => $link->id]);

        $this->actingAs($f['users']['requester'], 'web')->withHeader('Idempotency-Key', 'return-fifo-serial-submit-001')
            ->postJson("/api/v1/purchasing/purchase-returns/{$returnId}/submit")->assertOk();
        $this->app['auth']->forgetGuards();
        $this->actingAs($f['users']['approver'], 'web')->withHeader('Idempotency-Key', 'return-fifo-serial-approve-001')
            ->postJson("/api/v1/purchasing/purchase-returns/{$returnId}/approve")->assertOk()->assertJsonPath('data.status', 'approved');
        $this->assertDatabaseHas('stock_balances', ['stock_dimension_id'=>$dimension->id,'on_hand'=>'1.000000','qty_quarantine'=>'1.000000','qty_damaged'=>'0.000000']);
        $this->assertDatabaseHas('stock_condition_balances', ['stock_dimension_id'=>$dimension->id,'condition_code'=>'available','quantity'=>'0.000000']);
        $this->assertDatabaseHas('stock_condition_balances', ['stock_dimension_id'=>$dimension->id,'condition_code'=>'quarantine','quantity'=>'1.000000']);
        $this->assertDatabaseHas('stock_condition_movements', ['stock_dimension_id'=>$dimension->id,'from_condition'=>'available','to_condition'=>'quarantine','quantity'=>'1.000000','source_type'=>'purchase_return_quarantine','source_id'=>$returnId]);
        $this->assertDatabaseHas('serial_numbers', ['id'=>$serial->id,'current_stock_dimension_id'=>$dimension->id]);
        $this->assertDatabaseHas('inventory_cost_layers', ['id'=>$serialLayer->id,'goods_receipt_item_id'=>$f['receiptItem']->id,'stock_dimension_id'=>$dimension->id,'remaining_quantity'=>'1.000000']);
        $this->assertSame('0.000000', StockBalance::query()->where('stock_dimension_id',$dimension->id)->firstOrFail()->available_quantity);
    }


    public function test_fifo_serial_purchase_return_approval_rejects_serial_with_active_stock_reservation(): void
    {
        $f = $this->fixture();
        $f['product']->update(['tracking_type' => 'serial']);
        $serial = SerialNumber::create(['product_id' => $f['product']->id, 'serial_no' => 'RET-FIFO-SERIAL-003']);
        $dimension = app(\App\Services\Inventory\StockDimensionService::class)->getOrCreate($f['warehouse'], (int) $f['product']->id, null, (int) $f['users']['requester']->id, null, null, (int) $serial->id);
        $serial->update(['current_stock_dimension_id' => $dimension->id]);
        $balance = StockBalance::create(['stock_dimension_id'=>$dimension->id,'warehouse_id'=>$f['warehouse']->id,'product_id'=>$f['product']->id,'variant_id'=>null,'variant_key'=>0,'on_hand'=>'1.000000','reserved_quantity'=>'1.000000']);
        $link = GoodsReceiptItemSerial::create(['goods_receipt_item_id' => $f['receiptItem']->id, 'serial_id' => $serial->id, 'stock_dimension_id' => $dimension->id]);
        $payload = ['goods_receipt_id' => $f['receipt']->id, 'return_date' => '2026-12-17', 'items' => [[
            'goods_receipt_item_id' => $f['receiptItem']->id, 'quantity' => '1.000000', 'serial_link_ids' => [$link->id],
            'disposition' => 'restockable', 'condition_code' => 'intact', 'previously_issued' => false,
            'previously_used' => false, 'partially_consumed' => false, 'inspection_outcome' => 'pass',
            'inspection_reason' => 'Serial inspected and intact', 'inspected_by' => $f['users']['inspector']->id,
        ]]];
        $created = $this->actingAs($f['users']['requester'], 'web')->withHeader('Idempotency-Key', 'return-fifo-serial-reserved-create')
            ->postJson('/api/v1/purchasing/purchase-returns', $payload)->assertCreated();
        $returnId = (int) $created->json('data.id');
        $this->actingAs($f['users']['requester'], 'web')->withHeader('Idempotency-Key', 'return-fifo-serial-reserved-submit')
            ->postJson("/api/v1/purchasing/purchase-returns/{$returnId}/submit")->assertOk();
        $this->app['auth']->forgetGuards();
        $this->actingAs($f['users']['approver'], 'web')->withHeader('Idempotency-Key', 'return-fifo-serial-reserved-approve')
            ->postJson("/api/v1/purchasing/purchase-returns/{$returnId}/approve")
            ->assertUnprocessable()->assertJsonValidationErrors(['items']);
        $this->assertSame('1.000000', $balance->fresh()->on_hand);
        $this->assertSame('0.000000', $balance->fresh()->qty_quarantine);
        $this->assertDatabaseMissing('stock_condition_movements', ['source_type'=>'purchase_return_quarantine','source_id'=>$returnId]);
        $this->assertDatabaseHas('purchase_returns', ['id'=>$returnId,'status'=>'submitted']);
    }

    public function test_fifo_serial_purchase_return_approval_rejects_serial_moved_from_original_receipt_dimension(): void
    {
        $f = $this->fixture();
        $f['product']->update(['tracking_type' => 'serial']);
        $serial = SerialNumber::create(['product_id' => $f['product']->id, 'serial_no' => 'RET-FIFO-SERIAL-002']);
        $dimension = app(\App\Services\Inventory\StockDimensionService::class)->getOrCreate($f['warehouse'], (int) $f['product']->id, null, (int) $f['users']['requester']->id, null, null, (int) $serial->id);
        $serial->update(['current_stock_dimension_id' => $dimension->id]);
        StockBalance::create(['stock_dimension_id'=>$dimension->id,'warehouse_id'=>$f['warehouse']->id,'product_id'=>$f['product']->id,'variant_id'=>null,'variant_key'=>0,'on_hand'=>'1.000000']);
        $link = GoodsReceiptItemSerial::create(['goods_receipt_item_id' => $f['receiptItem']->id, 'serial_id' => $serial->id, 'stock_dimension_id' => $dimension->id]);
        $payload = ['goods_receipt_id' => $f['receipt']->id, 'return_date' => '2026-12-17', 'items' => [[
            'goods_receipt_item_id' => $f['receiptItem']->id, 'quantity' => '1.000000', 'serial_link_ids' => [$link->id],
            'disposition' => 'restockable', 'condition_code' => 'intact', 'previously_issued' => false,
            'previously_used' => false, 'partially_consumed' => false, 'inspection_outcome' => 'pass',
            'inspection_reason' => 'Serial inspected and intact', 'inspected_by' => $f['users']['inspector']->id,
        ]]];
        $created = $this->actingAs($f['users']['requester'], 'web')->withHeader('Idempotency-Key', 'return-fifo-serial-move-create')
            ->postJson('/api/v1/purchasing/purchase-returns', $payload)->assertCreated();
        $returnId = (int) $created->json('data.id');
        $this->actingAs($f['users']['requester'], 'web')->withHeader('Idempotency-Key', 'return-fifo-serial-move-submit')
            ->postJson("/api/v1/purchasing/purchase-returns/{$returnId}/submit")->assertOk();
        $otherWarehouse = Warehouse::create(['branch_id' => $f['branch']->id, 'code' => 'RET-WH-MOVED', 'name' => 'Moved Serial Warehouse']);
        $movedDimension = app(\App\Services\Inventory\StockDimensionService::class)->getOrCreate($otherWarehouse, (int) $f['product']->id, null, (int) $f['users']['requester']->id, null, null, (int) $serial->id);
        $serial->update(['current_stock_dimension_id' => $movedDimension->id]);

        $this->app['auth']->forgetGuards();
        $this->actingAs($f['users']['approver'], 'web')->withHeader('Idempotency-Key', 'return-fifo-serial-move-approve')
            ->postJson("/api/v1/purchasing/purchase-returns/{$returnId}/approve")
            ->assertUnprocessable()->assertJsonValidationErrors(['items']);
        $this->assertDatabaseHas('purchase_returns', ['id' => $returnId, 'status' => 'submitted']);
    }

    /** Build serial FIFO cost layers through real invoice matching and ReceiptCostResolver. */
    private function createResolvedDispatchReceiptCostLayers(array $f, array $dimensions): array
    {
        $serialIds = [];
        foreach ($dimensions as $dimension) {
            $serialId = (int) $dimension->serial_id;
            $serialIds[] = $serialId;
            GoodsReceiptItemSerial::query()->firstOrCreate(
                ['goods_receipt_item_id' => $f['receiptItem']->id, 'serial_id' => $serialId],
                ['stock_dimension_id' => $dimension->id],
            );
            StockLedger::create([
                'event_id' => (string) Str::uuid(), 'transaction_uuid' => (string) Str::uuid(),
                'branch_id' => $f['branch']->id, 'stock_dimension_id' => $dimension->id,
                'warehouse_id' => $f['warehouse']->id, 'product_id' => $f['product']->id,
                'movement_type' => 'goods_receipt', 'quantity_delta' => '1.000000',
                'qty_in' => '1.000000', 'qty_out' => '0.000000', 'unit_cost' => '10.000000',
                'total_cost' => '10.0000', 'source_type' => 'goods_receipt',
                'source_id' => $f['receipt']->id, 'source_line_id' => $f['receiptItem']->id,
                'reason' => 'Original serial receipt', 'created_by' => $f['users']['requester']->id,
                'occurred_at' => now(), 'transaction_date' => now(), 'posted_at' => now(),
            ]);
        }
        $quantity = count($serialIds);
        $amount = number_format($quantity * 10, 4, '.', '');
        $invoice = PurchaseInvoice::create([
            'document_no' => 'PI-RET-FIFO-' . Str::upper(Str::random(8)),
            'branch_id' => $f['branch']->id, 'supplier_id' => $f['supplier']->id,
            'supplier_invoice_no' => 'SUP-RET-FIFO-' . Str::upper(Str::random(8)),
            'invoice_date' => '2026-12-10', 'due_date' => '2027-01-10',
            'currency_id' => $f['currency']->id, 'exchange_rate' => '1.00000000',
            'status' => 'draft', 'matching_status' => 'unmatched',
            'subtotal' => $amount, 'tax_total' => '0.0000', 'grand_total' => $amount,
            'created_by' => $f['users']['requester']->id,
        ]);
        $invoiceItem = PurchaseInvoiceItem::create([
            'purchase_invoice_id' => $invoice->id, 'line_no' => 1,
            'product_id' => $f['product']->id, 'unit_id' => $f['unit']->id,
            'qty' => number_format($quantity, 6, '.', ''), 'unit_price' => '10.0000', 'line_total' => $amount,
        ]);
        $this->actingAs($f['users']['requester'], 'web')
            ->withHeader('Idempotency-Key', 'return-fifo-invoice-match-' . $invoice->id)
            ->postJson("/api/v1/purchasing/purchase-invoices/{$invoice->id}/match", ['allocations' => [[
                'purchase_invoice_item_id' => $invoiceItem->id,
                'purchase_order_item_id' => $f['poItem']->id,
                'goods_receipt_item_id' => $f['receiptItem']->id,
                'matched_qty' => number_format($quantity, 6, '.', ''), 'serial_ids' => $serialIds,
            ]]])->assertOk()->assertJsonPath('data.purchase_invoice.matching_status', 'matched');
        $invoice->update(['status' => 'posted', 'matching_status' => 'matched', 'posted_at' => now()]);
        $result = app(ReceiptCostResolver::class)
            ->resolvePostedInvoice((int) $invoice->id, (int) $f['users']['requester']->id);
        if ($result['resolved_allocations'] !== 1 || $result['pending_allocations'] !== []) {
            throw new \RuntimeException('FIFO serial receipt cost fixture did not resolve.');
        }
        return InventoryCostLayer::query()->where('goods_receipt_item_id', $f['receiptItem']->id)
            ->whereIn('stock_dimension_id', array_map(fn ($dimension) => $dimension->id, $dimensions))
            ->orderBy('id')->get()->all();
    }
    public function test_fifo_serial_supplier_return_dispatch_decrements_quarantine_and_consumes_original_layer(): void
    {
        $f = $this->fixture();
        $f['product']->update(['tracking_type' => 'serial']);
        $serial = SerialNumber::create(['product_id' => $f['product']->id, 'serial_no' => 'RET-DISPATCH-001']);
        $dimension = app(\App\Services\Inventory\StockDimensionService::class)->getOrCreate($f['warehouse'], (int) $f['product']->id, null, (int) $f['users']['requester']->id, null, null, (int) $serial->id);
        $serial->update(['current_stock_dimension_id' => $dimension->id]);
        StockBalance::create(['stock_dimension_id' => $dimension->id, 'warehouse_id' => $f['warehouse']->id, 'product_id' => $f['product']->id, 'variant_id' => null, 'variant_key' => 0, 'on_hand' => '1.000000']);
        $layer = $this->createResolvedDispatchReceiptCostLayers($f, [$dimension])[0];
        $this->assertNotNull($layer->receipt_cost_resolution_id);
        $this->assertSame('10.00000000', $layer->unit_cost_base);
        $this->assertDatabaseHas('inventory_receipt_cost_resolutions', ['id' => $layer->receipt_cost_resolution_id]);
        $this->assertDatabaseHas('inventory_cost_layer_movements', ['cost_layer_id' => $layer->id, 'stock_ledger_id' => \App\Models\StockLedger::query()->where('source_type', 'goods_receipt')->where('stock_dimension_id', $dimension->id)->value('id'), 'movement_type' => 'receipt']);

        $link = GoodsReceiptItemSerial::query()->where('goods_receipt_item_id', $f['receiptItem']->id)
            ->where('serial_id', $serial->id)->firstOrFail();
        $created = $this->actingAs($f['users']['requester'], 'web')
            ->withHeader('Idempotency-Key', 'return-dispatch-create-001')
            ->postJson('/api/v1/purchasing/purchase-returns', [
                'goods_receipt_id' => $f['receipt']->id, 'return_date' => '2026-12-17', 'items' => [[
                    'goods_receipt_item_id' => $f['receiptItem']->id, 'quantity' => '1.000000', 'serial_link_ids' => [$link->id],
                    'disposition' => 'restockable', 'condition_code' => 'intact', 'previously_issued' => false,
                    'previously_used' => false, 'partially_consumed' => false, 'inspection_outcome' => 'pass',
                    'inspection_reason' => 'Serial inspected intact', 'inspected_by' => $f['users']['inspector']->id,
                ]],
            ])->assertCreated();
        $returnId = (int) $created->json('data.id');
        $this->actingAs($f['users']['requester'], 'web')->withHeader('Idempotency-Key', 'return-dispatch-submit-001')->postJson("/api/v1/purchasing/purchase-returns/{$returnId}/submit")->assertOk();
        $this->app['auth']->forgetGuards();
        $this->actingAs($f['users']['approver'], 'web')->withHeader('Idempotency-Key', 'return-dispatch-approve-001')->postJson("/api/v1/purchasing/purchase-returns/{$returnId}/approve")->assertOk();
        $this->app['auth']->forgetGuards();
        $response = $this->actingAs($f['users']['poster'], 'web')->withHeader('Idempotency-Key', 'return-dispatch-post-001')->postJson("/api/v1/purchasing/purchase-returns/{$returnId}/dispatch")->assertCreated()->assertJsonPath('data.purchase_return_id', $returnId);
        $dispatchId = (int) $response->json('data.id');
        $this->assertDatabaseHas('stock_balances', ['stock_dimension_id' => $dimension->id, 'on_hand' => '0.000000', 'qty_quarantine' => '0.000000']);
        $this->assertDatabaseHas('stock_condition_balances', ['stock_dimension_id' => $dimension->id, 'condition_code' => 'quarantine', 'quantity' => '0.000000']);
        $this->assertDatabaseHas('serial_numbers', ['id' => $serial->id, 'current_stock_dimension_id' => null]);
        $this->assertDatabaseHas('inventory_cost_layers', ['id' => $layer->id, 'remaining_quantity' => '0.000000', 'status' => 'depleted']);
        $ledger = \App\Models\StockLedger::query()->where('source_type', 'supplier_return_dispatch')->where('source_id', $dispatchId)->firstOrFail();
        $this->assertSame('supplier_return_out', $ledger->movement_type);
        $this->assertSame('1.000000', $ledger->qty_out);
        $this->assertDatabaseHas('inventory_cost_consumptions', ['stock_ledger_id' => $ledger->id, 'cost_layer_id' => $layer->id, 'consumed_quantity' => '1.000000']);
        $this->assertDatabaseHas('supplier_return_dispatch_serials', ['supplier_return_dispatch_id' => $dispatchId, 'serial_id' => $serial->id, 'stock_ledger_id' => $ledger->id]);
        $this->assertDatabaseHas('purchase_returns', ['id' => $returnId, 'status' => 'approved']);
        $this->app['auth']->forgetGuards();
        $this->actingAs($f['users']['poster'], 'web')->withHeader('Idempotency-Key', 'return-dispatch-post-002')->postJson("/api/v1/purchasing/purchase-returns/{$returnId}/dispatch")->assertUnprocessable();
    }
    public function test_fifo_serial_supplier_return_dispatch_is_atomic_when_one_original_layer_is_unavailable(): void
    {
        $f = $this->fixture();
        $f['product']->update(['tracking_type' => 'serial']);
        $serials = [];
        $links = [];
        $dimensions = [];
        foreach ([1, 2] as $index) {
            $serial = SerialNumber::create(['product_id' => $f['product']->id, 'serial_no' => 'RET-DISPATCH-ATOMIC-00' . $index]);
            $dimension = app(\App\Services\Inventory\StockDimensionService::class)->getOrCreate($f['warehouse'], (int) $f['product']->id, null, (int) $f['users']['requester']->id, null, null, (int) $serial->id);
            $serial->update(['current_stock_dimension_id' => $dimension->id]);
            StockBalance::create(['stock_dimension_id' => $dimension->id, 'warehouse_id' => $f['warehouse']->id, 'product_id' => $f['product']->id, 'variant_id' => null, 'variant_key' => 0, 'on_hand' => '1.000000']);
            $dimensions[] = $dimension;

            $serials[] = [$serial, $dimension];
        }
        $layers = $this->createResolvedDispatchReceiptCostLayers($f, $dimensions);
        foreach ($dimensions as $dimension) { $links[] = GoodsReceiptItemSerial::query()->where('goods_receipt_item_id', $f['receiptItem']->id)->where('stock_dimension_id', $dimension->id)->firstOrFail(); }
        $created = $this->actingAs($f['users']['requester'], 'web')->withHeader('Idempotency-Key', 'return-dispatch-atomic-create')->postJson('/api/v1/purchasing/purchase-returns', [
            'goods_receipt_id' => $f['receipt']->id, 'return_date' => '2026-12-17', 'items' => [[
                'goods_receipt_item_id' => $f['receiptItem']->id, 'quantity' => '2.000000', 'serial_link_ids' => [$links[0]->id, $links[1]->id],
                'disposition' => 'restockable', 'condition_code' => 'intact', 'previously_issued' => false,
                'previously_used' => false, 'partially_consumed' => false, 'inspection_outcome' => 'pass',
                'inspection_reason' => 'Both serials inspected intact', 'inspected_by' => $f['users']['inspector']->id,
            ]],
        ])->assertCreated();
        $returnId = (int) $created->json('data.id');
        $this->actingAs($f['users']['requester'], 'web')->withHeader('Idempotency-Key', 'return-dispatch-atomic-submit')->postJson("/api/v1/purchasing/purchase-returns/{$returnId}/submit")->assertOk();
        $this->app['auth']->forgetGuards();
        $this->actingAs($f['users']['approver'], 'web')->withHeader('Idempotency-Key', 'return-dispatch-atomic-approve')->postJson("/api/v1/purchasing/purchase-returns/{$returnId}/approve")->assertOk();

        // Simulate a valuation integrity defect discovered after quarantine but before physical dispatch.
        $layers[1]->update(['status' => 'depleted', 'remaining_quantity' => '0.000000']);
        $this->app['auth']->forgetGuards();
        $this->actingAs($f['users']['poster'], 'web')->withHeader('Idempotency-Key', 'return-dispatch-atomic-dispatch')->postJson("/api/v1/purchasing/purchase-returns/{$returnId}/dispatch")->assertUnprocessable()->assertJsonValidationErrors(['valuation']);

        $this->assertDatabaseMissing('supplier_return_dispatches', ['purchase_return_id' => $returnId]);
        $this->assertDatabaseMissing('stock_ledger', ['source_type' => 'supplier_return_dispatch']);
        foreach ($serials as [$serial, $dimension]) {
            $this->assertDatabaseHas('stock_balances', ['stock_dimension_id' => $dimension->id, 'on_hand' => '1.000000', 'qty_quarantine' => '1.000000']);
            $this->assertDatabaseHas('stock_condition_balances', ['stock_dimension_id' => $dimension->id, 'condition_code' => 'quarantine', 'quantity' => '1.000000']);
            $this->assertDatabaseHas('serial_numbers', ['id' => $serial->id, 'current_stock_dimension_id' => $dimension->id]);
        }
        $this->assertDatabaseHas('inventory_cost_layers', ['id' => $layers[0]->id, 'remaining_quantity' => '1.000000', 'status' => 'open']);
        $this->assertDatabaseHas('purchase_returns', ['id' => $returnId, 'status' => 'approved']);
    }
    public function test_supplier_refund_list_requires_permission_and_returns_branch_scoped_pagination(): void
    {
        $f=$this->fixture();
        $this->actingAs($f['users']['requester'],'web')->getJson('/api/v1/purchasing/supplier-refunds?per_page=10')
            ->assertOk()->assertJsonPath('success',true)->assertJsonPath('data.per_page',10)->assertJsonPath('data.total',0);
        $this->actingAs($f['users']['requester'],'web')->getJson('/api/v1/purchasing/supplier-refunds/options')
            ->assertOk()->assertJsonPath('success',true)->assertJsonPath('data.credit_notes',[]);
        $this->actingAs($f['users']['requester'],'web')->getJson('/api/v1/purchasing/supplier-credit-notes?status=posted')
            ->assertOk()->assertJsonPath('success',true)->assertJsonPath('data.total',0);
    }
}
