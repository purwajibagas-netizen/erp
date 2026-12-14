<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierGroup;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\DecimalAmount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MultiItemOrdersApiTest extends TestCase
{
    use RefreshDatabase;

    private function actor(array $permissions): User
    {
        $user = User::create(['name'=>'Order Operator','email'=>'orders@example.test','password'=>'StrongPassword!123']);
        $role = Role::create(['code'=>'ORDER_OPERATOR','name'=>'Order Operator']);
        foreach ($permissions as $code) {
            $permission = Permission::create(['code'=>$code,'name'=>$code,'module'=>'orders']);
            $role->permissions()->attach($permission);
        }
        $user->roles()->attach($role, ['assigned_at'=>now()]);
        return $user;
    }

    private function references(): array
    {
        $branch = Branch::create(['code'=>'JKT','name'=>'Jakarta']);
        $warehouse = Warehouse::create(['branch_id' => $branch->id, 'code' => 'JKT-MAIN', 'name' => 'Jakarta Main']);
        $currency = Currency::create(['code'=>'IDR','name'=>'Rupiah','decimal_places'=>0]);
        $unit = Unit::create(['code'=>'PCS','name'=>'Pieces','unit_type'=>'quantity','decimal_places'=>0]);
        $category = ProductCategory::create(['code'=>'GENERAL','name'=>'General']);
        $products = [];
        foreach ([1,2] as $n) {
            $products[] = Product::create([
                'public_id'=>(string) \Illuminate\Support\Str::uuid(),'code'=>"ITEM-{$n}",'name'=>"Item {$n}",
                'category_id'=>$category->id,'product_type'=>'stock','base_unit_id'=>$unit->id,
                'tracking_type'=>'none','is_stock_item'=>true,'is_purchasable'=>true,'is_sellable'=>true,
            ]);
        }
        $customerGroup = CustomerGroup::create(['code'=>'RETAIL','name'=>'Retail']);
        $customer = Customer::create(['code'=>'CUST-1','name'=>'Customer','customer_group_id'=>$customerGroup->id]);
        $supplierGroup = SupplierGroup::create(['code'=>'LOCAL','name'=>'Local']);
        $supplier = Supplier::create(['code'=>'SUP-1','name'=>'Supplier','supplier_group_id'=>$supplierGroup->id]);
        return compact('branch','warehouse','currency','unit','products','customer','supplier');
    }

    public function test_sales_order_persists_multiple_items_atomically(): void
    {
        $refs = $this->references();
        $user = $this->actor(['sales.orders.manage']);
        $user->branchAccess()->attach($refs['branch']);
        $this->actingAs($user, 'web')->withHeader('Idempotency-Key', 'sales-order-request-0001')->postJson('/api/v1/sales/orders', [
            'branch_id'=>$refs['branch']->id,'customer_id'=>$refs['customer']->id,
            'order_date'=>'2026-12-11','currency_id'=>$refs['currency']->id,
            'items'=>[
                ['product_id'=>$refs['products'][0]->id,'qty_ordered'=>'2','unit_id'=>$refs['unit']->id,'unit_price'=>'100'],
                ['product_id'=>$refs['products'][1]->id,'qty_ordered'=>'3','unit_id'=>$refs['unit']->id,'unit_price'=>'50','discount_rate'=>'10'],
            ],
        ])->assertCreated()->assertJsonCount(2,'data.sales_order.items')->assertJsonPath('data.sales_order.subtotal','335.0000');
        $this->assertDatabaseCount('sales_orders',1);
        $this->assertDatabaseCount('sales_order_items',2);
        $this->assertDatabaseHas('outbox_messages', ['event_type' => 'SalesOrderDraftCreated', 'aggregate_type' => 'sales_order']);
    }

    public function test_purchase_order_persists_multiple_items_atomically(): void
    {
        $refs = $this->references();
        $user = $this->actor(['purchasing.orders.manage']);
        $user->branchAccess()->attach($refs['branch']);
        $this->actingAs($user, 'web')->withHeader('Idempotency-Key', 'purchase-order-request-0001')->postJson('/api/v1/purchasing/orders', [
            'branch_id'=>$refs['branch']->id,'warehouse_id'=>$refs['warehouse']->id,'supplier_id'=>$refs['supplier']->id,
            'order_date'=>'2026-12-11','expected_date'=>'2026-12-15','currency_id'=>$refs['currency']->id,
            'items'=>[
                ['product_id'=>$refs['products'][0]->id,'qty_ordered'=>'2','unit_id'=>$refs['unit']->id,'unit_price'=>'100'],
                ['product_id'=>$refs['products'][1]->id,'qty_ordered'=>'3','unit_id'=>$refs['unit']->id,'unit_price'=>'50'],
            ],
        ])->assertCreated()->assertJsonCount(2,'data.purchase_order.items')->assertJsonPath('data.purchase_order.subtotal','350.0000');
        $this->assertDatabaseCount('purchase_orders',1);
        $this->assertDatabaseHas('purchase_orders', ['warehouse_id' => $refs['warehouse']->id]);
        $this->assertDatabaseCount('purchase_order_items',2);
        $this->assertDatabaseHas('outbox_messages', ['event_type' => 'PurchaseOrderDraftCreated', 'aggregate_type' => 'purchase_order']);
    }



    public function test_sales_order_creation_is_idempotent_and_rejects_key_reuse_with_different_payload(): void
    {
        $refs = $this->references();
        $user = $this->actor(['sales.orders.manage']);
        $user->branchAccess()->attach($refs['branch']);
        $payload = [
            'branch_id' => $refs['branch']->id,
            'customer_id' => $refs['customer']->id,
            'order_date' => '2026-12-11',
            'currency_id' => $refs['currency']->id,
            'items' => [
                ['product_id' => $refs['products'][0]->id, 'qty_ordered' => '2', 'unit_id' => $refs['unit']->id, 'unit_price' => '100'],
            ],
        ];

        $this->actingAs($user, 'web');
        $first = $this->withHeader('Idempotency-Key', 'sales-order-create-0001')
            ->postJson('/api/v1/sales/orders', $payload)
            ->assertCreated();
        $replay = $this->withHeader('Idempotency-Key', 'sales-order-create-0001')
            ->postJson('/api/v1/sales/orders', $payload)
            ->assertCreated();

        $this->assertSame($first->getContent(), $replay->getContent());
        $this->assertDatabaseCount('sales_orders', 1);
        $this->assertDatabaseCount('sales_order_items', 1);
        $this->assertDatabaseCount('outbox_messages', 1);

        $changedPayload = $payload;
        $changedPayload['order_date'] = '2026-12-12';
        $this->withHeader('Idempotency-Key', 'sales-order-create-0001')
            ->postJson('/api/v1/sales/orders', $changedPayload)
            ->assertConflict();
        $this->assertDatabaseCount('sales_orders', 1);
    }


    public function test_sales_order_draft_update_replaces_lines_and_recalculates_totals_atomically(): void
    {
        $refs = $this->references();
        $user = $this->actor(['sales.orders.manage']);
        $user->branchAccess()->attach($refs['branch']);

        $created = $this->actingAs($user, 'web')
            ->withHeader('Idempotency-Key', 'sales-draft-update-create')
            ->postJson('/api/v1/sales/orders', [
                'branch_id' => $refs['branch']->id,
                'customer_id' => $refs['customer']->id,
                'order_date' => '2026-12-11',
                'currency_id' => $refs['currency']->id,
                'items' => [[
                    'product_id' => $refs['products'][0]->id,
                    'qty_ordered' => '1',
                    'unit_id' => $refs['unit']->id,
                    'unit_price' => '100',
                ]],
            ])->assertCreated();
        $orderId = $created->json('data.sales_order.id');
        $documentNo = $created->json('data.sales_order.document_no');

        $this->withHeader('Idempotency-Key', 'sales-draft-update-0001')
            ->putJson('/api/v1/sales/orders/'.$orderId, [
                'branch_id' => $refs['branch']->id,
                'customer_id' => $refs['customer']->id,
                'order_date' => '2026-12-12',
                'currency_id' => $refs['currency']->id,
                'items' => [[
                    'product_id' => $refs['products'][1]->id,
                    'qty_ordered' => '2',
                    'unit_id' => $refs['unit']->id,
                    'unit_price' => '150',
                ]],
            ])->assertOk()
            ->assertJsonPath('data.sales_order.document_no', $documentNo)
            ->assertJsonPath('data.sales_order.subtotal', '300.0000')
            ->assertJsonCount(1, 'data.sales_order.items');

        $this->assertDatabaseCount('sales_order_items', 1);
        $this->assertDatabaseHas('sales_order_items', [
            'sales_order_id' => $orderId,
            'product_id' => $refs['products'][1]->id,
            'line_no' => 1,
        ]);
        $this->assertDatabaseHas('outbox_messages', [
            'event_type' => 'SalesOrderDraftUpdated',
            'aggregate_id' => (string) $orderId,
        ]);
    }

    public function test_purchase_order_draft_update_replaces_lines_and_recalculates_totals_atomically(): void
    {
        $refs = $this->references();
        $user = $this->actor(['purchasing.orders.manage']);
        $user->branchAccess()->attach($refs['branch']);

        $created = $this->actingAs($user, 'web')
            ->withHeader('Idempotency-Key', 'purchase-draft-update-create')
            ->postJson('/api/v1/purchasing/orders', [
                'branch_id' => $refs['branch']->id,
                'warehouse_id' => $refs['warehouse']->id,
                'supplier_id' => $refs['supplier']->id,
                'order_date' => '2026-12-11',
                'expected_date' => '2026-12-15',
                'currency_id' => $refs['currency']->id,
                'items' => [[
                    'product_id' => $refs['products'][0]->id,
                    'qty_ordered' => '1',
                    'unit_id' => $refs['unit']->id,
                    'unit_price' => '100',
                ]],
            ])->assertCreated();
        $orderId = $created->json('data.purchase_order.id');
        $documentNo = $created->json('data.purchase_order.document_no');

        $this->withHeader('Idempotency-Key', 'purchase-draft-update-0001')
            ->putJson('/api/v1/purchasing/orders/'.$orderId, [
                'branch_id' => $refs['branch']->id,
                'warehouse_id' => $refs['warehouse']->id,
                'supplier_id' => $refs['supplier']->id,
                'order_date' => '2026-12-12',
                'expected_date' => '2026-12-16',
                'currency_id' => $refs['currency']->id,
                'items' => [[
                    'product_id' => $refs['products'][1]->id,
                    'qty_ordered' => '2',
                    'unit_id' => $refs['unit']->id,
                    'unit_price' => '125',
                ]],
            ])->assertOk()
            ->assertJsonPath('data.purchase_order.document_no', $documentNo)
            ->assertJsonPath('data.purchase_order.subtotal', '250.0000')
            ->assertJsonCount(1, 'data.purchase_order.items');

        $this->assertDatabaseCount('purchase_order_items', 1);
        $this->assertDatabaseHas('purchase_order_items', [
            'purchase_order_id' => $orderId,
            'product_id' => $refs['products'][1]->id,
            'line_no' => 1,
        ]);
        $this->assertDatabaseHas('outbox_messages', [
            'event_type' => 'PurchaseOrderDraftUpdated',
            'aggregate_id' => (string) $orderId,
        ]);
    }

    public function test_order_line_amounts_use_exact_decimal_arithmetic_and_half_up_rounding(): void
    {
        $this->assertSame('0.0001', DecimalAmount::lineTotal('0.000050', '1.0000', '0'));
        $this->assertSame('0.0100', DecimalAmount::lineTotal('0.100000', '0.1000', '0'));
        $this->assertSame('0.0088', DecimalAmount::lineTotal('0.100000', '0.1000', '12.3456'));
        $this->assertSame('0.0200', DecimalAmount::add('0.0100', '0.0100'));
        $this->assertSame('0.750001', DecimalAmount::subtractQuantities('1.000001', '0.250000'));
        $this->assertSame(0, DecimalAmount::compareQuantities('1.000000', '1.000000'));
        $this->assertSame(1, DecimalAmount::compareQuantities('1.000001', '1.000000'));
    }


    public function test_order_detail_endpoints_enforce_branch_scope(): void
    {
        $refs = $this->references();
        $creator = $this->actor(['sales.orders.manage', 'sales.orders.view']);
        $creator->branchAccess()->attach($refs['branch']);

        $created = $this->actingAs($creator, 'web')->withHeader('Idempotency-Key', 'sales-order-scope-0001')->postJson('/api/v1/sales/orders', [
            'branch_id'=>$refs['branch']->id,'customer_id'=>$refs['customer']->id,
            'order_date'=>'2026-12-11','currency_id'=>$refs['currency']->id,
            'items'=>[
                ['product_id'=>$refs['products'][0]->id,'qty_ordered'=>'1.250000','unit_id'=>$refs['unit']->id,'unit_price'=>'10.0000'],
            ],
        ])->assertCreated();

        $orderId = $created->json('data.sales_order.id');
        $this->getJson('/api/v1/sales/orders/'.$orderId)
            ->assertOk()
            ->assertJsonPath('data.sales_order.id', $orderId)
            ->assertJsonCount(1, 'data.sales_order.items');

        $otherUser = User::create(['name'=>'Other Operator','email'=>'other-orders@example.test','password'=>'StrongPassword!123']);
        $viewerRole = Role::create(['code'=>'ORDER_VIEWER','name'=>'Order Viewer','is_super_admin'=>false]);
        $viewerRole->permissions()->attach(Permission::where('code', 'sales.orders.view')->first());
        $otherUser->roles()->attach($viewerRole, ['assigned_at'=>now()]);
        $this->assertFalse($otherUser->isSuperAdmin());
        $this->assertFalse($otherUser->canAccessBranch((int) $refs['branch']->id));

        // Reset cached guards so the next request is authenticated as the second user,
        // rather than reusing the first user's already-resolved Sanctum guard identity.
        $this->app['auth']->forgetGuards();

        $this->actingAs($otherUser, 'web')
            ->getJson('/api/v1/sales/orders/'.$orderId)
            ->assertForbidden();
    }

    public function test_order_creation_rejects_empty_item_collection(): void
    {
        $refs = $this->references();
        $user = $this->actor(['sales.orders.manage']);
        $user->branchAccess()->attach($refs['branch']);
        $this->actingAs($user, 'web')->withHeader('Idempotency-Key', 'sales-order-empty-0001')->postJson('/api/v1/sales/orders', [
            'branch_id'=>$refs['branch']->id,'customer_id'=>$refs['customer']->id,
            'order_date'=>'2026-12-11','currency_id'=>$refs['currency']->id,'items'=>[],
        ])->assertUnprocessable();
        $this->assertDatabaseCount('sales_orders',0);
    }

    public function test_sales_order_approval_uses_server_snapshot_and_updates_source_lifecycle(): void
    {
        $refs = $this->references();
        $submitter = $this->actor(['sales.orders.manage', 'workflow.requests.submit']);
        $approverRole = Role::create(['code' => 'SO_APPROVER', 'name' => 'Sales Order Approver']);
        $decidePermission = Permission::create(['code' => 'workflow.requests.decide', 'name' => 'Decide approval', 'module' => 'workflow']);
        $approverRole->permissions()->attach($decidePermission);
        $approver = User::create(['name' => 'SO Approver', 'email' => 'so-approver@example.test', 'password' => 'StrongPassword!123']);
        $approver->roles()->attach($approverRole, ['assigned_at' => now()]);
        foreach ([$submitter, $approver] as $user) {
            $user->branchAccess()->attach($refs['branch']);
        }

        $created = $this->actingAs($submitter, 'web')
            ->withHeader('Idempotency-Key', 'sales-order-approval-create')
            ->postJson('/api/v1/sales/orders', [
                'branch_id' => $refs['branch']->id,
                'customer_id' => $refs['customer']->id,
                'order_date' => '2026-12-11',
                'currency_id' => $refs['currency']->id,
                'items' => [[
                    'product_id' => $refs['products'][0]->id,
                    'qty_ordered' => '2',
                    'unit_id' => $refs['unit']->id,
                    'unit_price' => '100',
                ]],
            ])->assertCreated();
        $orderId = $created->json('data.sales_order.id');

        $definition = \App\Models\WorkflowDefinition::create([
            'code' => 'SO_APPROVAL_TEST',
            'name' => 'Sales Order Approval',
            'document_type' => 'sales_order',
            'is_active' => true,
        ]);
        $version = $definition->versions()->create([
            'version_no' => 1,
            'status' => 'draft',
            'prevent_self_approval' => true,
            'created_by' => $submitter->id,
        ]);
        $version->steps()->create([
            'step_no' => 1,
            'name' => 'Approver',
            'approval_mode' => 'serial',
            'approver_type' => 'role',
            'approver_role_id' => $approverRole->id,
            'is_required' => true,
        ]);
        $version->update(['status' => 'published', 'published_by' => $submitter->id, 'published_at' => now()]);

        $submitted = $this->withHeader('Idempotency-Key', 'sales-order-approval-submit')
            ->postJson('/api/v1/workflow/approval-requests', [
                'document_type' => 'sales_order',
                'document_id' => (string) $orderId,
                'branch_id' => $refs['branch']->id,
                'amount' => '200.0000',
                'currency_id' => $refs['currency']->id,
                'document_hash' => str_repeat('a', 64),
            ])->assertCreated();
        $approvalId = $submitted->json('data.approval_request.id');

        $this->assertDatabaseHas('sales_orders', ['id' => $orderId, 'status' => 'pending_approval']);
        $this->assertNotSame(str_repeat('a', 64), $submitted->json('data.approval_request.document_hash'));

        $this->app['auth']->forgetGuards();
        $this->actingAs($approver, 'web')
            ->postJson("/api/v1/workflow/approval-requests/{$approvalId}/approve", ['comment' => 'Approved'])
            ->assertOk()
            ->assertJsonPath('data.approval_request.status', 'approved');

        $this->assertDatabaseHas('sales_orders', ['id' => $orderId, 'status' => 'approved']);
        $this->assertNotNull(\App\Models\SalesOrder::findOrFail($orderId)->approved_at);
    }

    public function test_purchase_order_approval_rejects_mismatched_amount_and_keeps_draft(): void
    {
        $refs = $this->references();
        $submitter = $this->actor(['purchasing.orders.manage', 'workflow.requests.submit']);
        $submitter->branchAccess()->attach($refs['branch']);
        $created = $this->actingAs($submitter, 'web')
            ->withHeader('Idempotency-Key', 'purchase-order-approval-create')
            ->postJson('/api/v1/purchasing/orders', [
                'branch_id' => $refs['branch']->id,
                'warehouse_id' => $refs['warehouse']->id,
                'supplier_id' => $refs['supplier']->id,
                'order_date' => '2026-12-11',
                'expected_date' => '2026-12-15',
                'currency_id' => $refs['currency']->id,
                'items' => [[
                    'product_id' => $refs['products'][0]->id,
                    'qty_ordered' => '2',
                    'unit_id' => $refs['unit']->id,
                    'unit_price' => '100',
                ]],
            ])->assertCreated();
        $orderId = $created->json('data.purchase_order.id');

        $this->postJson('/api/v1/workflow/approval-requests', [
            'document_type' => 'purchase_order',
            'document_id' => (string) $orderId,
            'branch_id' => $refs['branch']->id,
            'amount' => '199.0000',
            'currency_id' => $refs['currency']->id,
        ])->assertUnprocessable();

        $this->assertDatabaseHas('purchase_orders', ['id' => $orderId, 'status' => 'draft']);
        $this->assertDatabaseCount('approval_requests', 0);
    }

    public function test_changed_sales_order_snapshot_invalidates_pending_approval(): void
    {
        $refs = $this->references();
        $submitter = $this->actor(['sales.orders.manage', 'workflow.requests.submit']);
        $approverRole = Role::create(['code' => 'SO_CHANGE_APPROVER', 'name' => 'Sales Order Change Approver']);
        $approverRole->permissions()->attach(Permission::create(['code' => 'workflow.requests.decide', 'name' => 'Decide approval', 'module' => 'workflow']));
        $approver = User::create(['name' => 'SO Change Approver', 'email' => 'so-change-approver@example.test', 'password' => 'StrongPassword!123']);
        $approver->roles()->attach($approverRole, ['assigned_at' => now()]);
        foreach ([$submitter, $approver] as $user) { $user->branchAccess()->attach($refs['branch']); }

        $created = $this->actingAs($submitter, 'web')->withHeader('Idempotency-Key', 'sales-order-stale-create')->postJson('/api/v1/sales/orders', [
            'branch_id' => $refs['branch']->id, 'customer_id' => $refs['customer']->id,
            'order_date' => '2026-12-11', 'currency_id' => $refs['currency']->id,
            'items' => [['product_id' => $refs['products'][0]->id, 'qty_ordered' => '2', 'unit_id' => $refs['unit']->id, 'unit_price' => '100']],
        ])->assertCreated();
        $orderId = $created->json('data.sales_order.id');

        $definition = \App\Models\WorkflowDefinition::create(['code' => 'SO_STALE_TEST', 'name' => 'Sales Order Stale Test', 'document_type' => 'sales_order', 'is_active' => true]);
        $version = $definition->versions()->create(['version_no' => 1, 'status' => 'draft', 'prevent_self_approval' => true, 'created_by' => $submitter->id]);
        $version->steps()->create(['step_no' => 1, 'name' => 'Approver', 'approval_mode' => 'serial', 'approver_type' => 'role', 'approver_role_id' => $approverRole->id, 'is_required' => true]);
        $version->update(['status' => 'published', 'published_by' => $submitter->id, 'published_at' => now()]);

        $submitted = $this->withHeader('Idempotency-Key', 'sales-order-stale-submit')->postJson('/api/v1/workflow/approval-requests', [
            'document_type' => 'sales_order', 'document_id' => (string) $orderId, 'branch_id' => $refs['branch']->id,
            'amount' => '200.0000', 'currency_id' => $refs['currency']->id,
        ])->assertCreated();
        $approvalId = $submitted->json('data.approval_request.id');

        $order = \App\Models\SalesOrder::query()->with('items')->findOrFail($orderId);
        $line = $order->items->firstOrFail();
        $line->update(['unit_price' => '150.0000', 'line_total' => '300.0000']);
        $order->update(['subtotal' => '300.0000', 'grand_total' => '300.0000']);

        $this->app['auth']->forgetGuards();
        $this->actingAs($approver, 'web')
            ->postJson("/api/v1/workflow/approval-requests/{$approvalId}/approve", ['comment' => 'Check changed document'])
            ->assertStatus(409);

        $this->assertDatabaseHas('approval_requests', ['id' => $approvalId, 'status' => 'invalidated']);
        $this->assertDatabaseHas('sales_orders', ['id' => $orderId, 'status' => 'approval_invalidated']);
        $this->assertDatabaseHas('outbox_messages', ['event_type' => 'ApprovalRequestInvalidated', 'aggregate_id' => (string) $approvalId]);
    }
}
