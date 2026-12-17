<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Currency;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\PurchaseRequest;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class RfqSupplierQuotationApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_approved_purchase_request_can_be_issued_as_rfq_and_supplier_quotation_submitted(): void
    {
        Artisan::call('db:seed', ['--class' => \Database\Seeders\CurrencyBaseSeeder::class]);
        $idr = Currency::query()->where('code', 'IDR')->firstOrFail();
        $usd = Currency::create(['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$', 'decimal_places' => 2, 'is_active' => true]);
        DB::table('exchange_rates')->insert([
            'from_currency_id' => $usd->id,
            'to_currency_id' => $idr->id,
            'effective_date' => '2026-12-01',
            'rate' => '16000.00000000',
            'source' => 'Automated feature test',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $branch = Branch::create(['code' => 'RFQ-BR', 'name' => 'RFQ Branch']);
        $warehouse = Warehouse::create(['branch_id' => $branch->id, 'code' => 'RFQ-WH', 'name' => 'RFQ Warehouse']);
        $user = User::create(['name' => 'Buyer', 'email' => 'rfq.buyer@example.test', 'password' => 'StrongPassword!123']);
        $role = Role::create(['code' => 'RFQ_BUYER', 'name' => 'RFQ Buyer']);
        foreach (['purchasing.rfqs.view', 'purchasing.rfqs.manage', 'purchasing.quotations.view', 'purchasing.quotations.manage'] as $code) {
            $role->permissions()->attach(Permission::create(['code' => $code, 'name' => $code, 'module' => 'purchasing']));
        }
        $user->roles()->attach($role, ['assigned_at' => now()]);
        $user->branchAccess()->attach($branch);

        $unit = Unit::create(['code' => 'RFQ-PCS', 'name' => 'Pieces', 'unit_type' => 'quantity', 'decimal_places' => 0]);
        $category = ProductCategory::create(['code' => 'RFQ-CAT', 'name' => 'RFQ Category']);
        $product = Product::create([
            'public_id' => (string) Str::uuid(), 'code' => 'RFQ-PROD', 'name' => 'RFQ Product',
            'category_id' => $category->id, 'product_type' => 'stock', 'base_unit_id' => $unit->id,
            'tracking_type' => 'none', 'is_stock_item' => true, 'is_purchasable' => true, 'is_sellable' => true,
        ]);
        $supplierGroupId = DB::table('supplier_groups')->insertGetId([
            'code' => 'RFQ-GROUP', 'name' => 'RFQ Supplier Group', 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $supplier = Supplier::create([
            'code' => 'RFQ-SUP-01', 'name' => 'RFQ Supplier', 'supplier_group_id' => $supplierGroupId,
            'email' => 'rfq.supplier@example.test', 'is_active' => true,
        ]);

        $purchaseRequest = PurchaseRequest::create([
            'document_no' => 'PR-RFQ-0001', 'branch_id' => $branch->id, 'warehouse_id' => $warehouse->id,
            'requested_by' => $user->id, 'request_date' => '2026-12-01', 'required_date' => '2026-12-20',
            'currency_id' => $idr->id, 'estimated_total' => '500.0000', 'status' => 'approved',
            'justification' => 'RFQ lifecycle integration test.',
        ]);
        $prItem = $purchaseRequest->items()->create([
            'line_no' => 1, 'product_id' => $product->id, 'qty' => '5.000000',
            'unit_id' => $unit->id, 'estimated_price' => '100.0000',
        ]);

        $rfqResponse = $this->actingAs($user, 'web')
            ->withHeader('Idempotency-Key', 'rfq-create-integration-001')
            ->postJson('/api/v1/purchasing/rfqs', [
                'purchase_request_id' => $purchaseRequest->id,
                'rfq_date' => '2026-12-01', 'closing_date' => '2026-12-20',
                'supplier_ids' => [$supplier->id],
            ])->assertCreated()
            ->assertJsonPath('data.rfq.status', 'draft')
            ->assertJsonPath('data.rfq.items.0.purchase_request_item_id', $prItem->id)
            ->assertJsonPath('data.rfq.suppliers.0.invitation_status', 'pending');
        $rfqId = (int) $rfqResponse->json('data.rfq.id');

        $this->actingAs($user, 'web')
            ->withHeader('Idempotency-Key', 'rfq-issue-integration-001')
            ->postJson("/api/v1/purchasing/rfqs/{$rfqId}/issue", [])
            ->assertOk()
            ->assertJsonPath('data.rfq.status', 'issued')
            ->assertJsonPath('data.rfq.suppliers.0.invitation_status', 'invited');

        $issuedRfq = \App\Models\Rfq::with('items')->findOrFail($rfqId);
        $quotationResponse = $this->actingAs($user, 'web')
            ->withHeader('Idempotency-Key', 'supplier-quotation-create-integration-001')
            ->postJson('/api/v1/purchasing/quotations', [
                'rfq_id' => $rfqId, 'supplier_id' => $supplier->id, 'currency_id' => $usd->id,
                'quotation_date' => '2026-12-02', 'valid_until' => '2026-12-18',
                'lead_time_days' => 12, 'supplier_reference' => 'SUP-Q-001',
                'items' => [['rfq_item_id' => $issuedRfq->items->first()->id, 'unit_price' => '2.5000']],
            ])->assertCreated()
            ->assertJsonPath('data.quotation.status', 'draft')
            ->assertJsonPath('data.quotation.currency.code', 'USD')
            ->assertJsonPath('data.quotation.exchange_rate', '16000.00000000')
            ->assertJsonPath('data.quotation.subtotal', '12.5000')
            ->assertJsonPath('data.quotation.base_subtotal', '200000.0000');
        $quotationId = (int) $quotationResponse->json('data.quotation.id');

        $uninvitedSupplier = Supplier::create([
            'code' => 'RFQ-SUP-02', 'name' => 'Uninvited Supplier',
            'supplier_group_id' => $supplier->supplier_group_id,
            'email' => 'rfq.uninvited@example.test', 'is_active' => true,
        ]);
        $this->actingAs($user, 'web')
            ->withHeader('Idempotency-Key', 'supplier-quotation-uninvited-guard-001')
            ->postJson('/api/v1/purchasing/quotations', [
                'rfq_id' => $rfqId, 'supplier_id' => $uninvitedSupplier->id, 'currency_id' => $usd->id,
                'quotation_date' => '2026-12-02',
                'items' => [['rfq_item_id' => $issuedRfq->items->first()->id, 'unit_price' => '2.5000']],
            ])->assertNotFound();

        $this->actingAs($user, 'web')
            ->withHeader('Idempotency-Key', 'supplier-quotation-submit-integration-001')
            ->postJson("/api/v1/purchasing/quotations/{$quotationId}/submit", [])
            ->assertOk()
            ->assertJsonPath('data.quotation.status', 'submitted');

        $this->assertDatabaseHas('rfqs', ['id' => $rfqId, 'status' => 'issued']);
        $this->assertDatabaseHas('rfq_suppliers', ['rfq_id' => $rfqId, 'supplier_id' => $supplier->id, 'invitation_status' => 'responded']);
        $this->assertDatabaseHas('supplier_quotations', ['id' => $quotationId, 'status' => 'submitted', 'base_subtotal' => '200000.0000']);
        $this->assertDatabaseHas('outbox_messages', ['event_type' => 'RfqIssued', 'aggregate_id' => (string) $rfqId]);
        $this->assertDatabaseHas('outbox_messages', ['event_type' => 'SupplierQuotationSubmitted', 'aggregate_id' => (string) $quotationId]);

        $this->actingAs($user, 'web')
            ->withHeader('Idempotency-Key', 'supplier-quotation-duplicate-integration-001')
            ->postJson('/api/v1/purchasing/quotations', [
                'rfq_id' => $rfqId, 'supplier_id' => $supplier->id, 'currency_id' => $usd->id,
                'quotation_date' => '2026-12-02',
                'items' => [['rfq_item_id' => $issuedRfq->items->first()->id, 'unit_price' => '2.5000']],
            ])->assertStatus(409);
    }

    public function test_rfq_cannot_be_created_from_unapproved_purchase_request(): void
    {
        Artisan::call('db:seed', ['--class' => \Database\Seeders\CurrencyBaseSeeder::class]);
        $idr = Currency::query()->where('code', 'IDR')->firstOrFail();
        $branch = Branch::create(['code' => 'RFQ-GUARD', 'name' => 'RFQ Guard Branch']);
        $warehouse = Warehouse::create(['branch_id' => $branch->id, 'code' => 'RFQ-GUARD-WH', 'name' => 'RFQ Guard Warehouse']);
        $user = User::create(['name' => 'Buyer Guard', 'email' => 'rfq.guard@example.test', 'password' => 'StrongPassword!123']);
        $role = Role::create(['code' => 'RFQ_GUARD', 'name' => 'RFQ Guard']);
        foreach (['purchasing.rfqs.view', 'purchasing.rfqs.manage'] as $code) {
            $role->permissions()->attach(Permission::create(['code' => $code, 'name' => $code, 'module' => 'purchasing']));
        }
        $user->roles()->attach($role, ['assigned_at' => now()]);
        $user->branchAccess()->attach($branch);
        $pr = PurchaseRequest::create([
            'document_no' => 'PR-RFQ-GUARD', 'branch_id' => $branch->id, 'warehouse_id' => $warehouse->id,
            'requested_by' => $user->id, 'request_date' => '2026-12-01', 'required_date' => '2026-12-20',
            'currency_id' => $idr->id, 'estimated_total' => '0.0000', 'status' => 'pending_approval',
            'justification' => 'Not approved.',
        ]);
        $this->actingAs($user, 'web')
            ->withHeader('Idempotency-Key', 'rfq-unapproved-pr-guard-001')
            ->postJson('/api/v1/purchasing/rfqs', [
                'purchase_request_id' => $pr->id, 'rfq_date' => '2026-12-01',
                'closing_date' => '2026-12-20', 'supplier_ids' => [999999],
            ])->assertStatus(422);
        $this->assertDatabaseMissing('rfqs', ['purchase_request_id' => $pr->id]);
    }
}
