<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Currency;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierGroup;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WorkflowDefinition;
use App\Models\WorkflowVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ApprovalWorkflowApiTest extends TestCase
{
    use RefreshDatabase;

    private function actor(string $email, array $permissions): User
    {
        $user = User::create(['name' => $email, 'email' => $email, 'password' => 'StrongPassword!123']);
        $role = Role::create(['code' => strtoupper(str_replace(['@', '.'], '_', $email)), 'name' => $email]);
        foreach ($permissions as $code) {
            $permission = Permission::firstOrCreate(
                ['code' => $code],
                ['name' => $code, 'module' => 'workflow'],
            );
            $role->permissions()->attach($permission);
        }
        $user->roles()->attach($role, ['assigned_at' => now()]);

        return $user;
    }

    private function workflow(Branch $branch, Role $approverRole, string $approvalMode = 'serial', string $documentType = 'test_sales_order'): WorkflowVersion
    {
        $creator = $this->actor('workflow-admin@example.test', ['workflow.definitions.manage']);
        $definition = WorkflowDefinition::create([
            'code' => 'SALES_ORDER_APPROVAL',
            'name' => 'Sales Order Approval',
            'document_type' => $documentType,
            'is_active' => true,
        ]);
        $version = $definition->versions()->create([
            'version_no' => 1,
            'status' => 'draft',
            'prevent_self_approval' => true,
            'created_by' => $creator->id,
            'published_by' => $creator->id,
            'published_at' => now(),
        ]);
        $version->steps()->create([
            'step_no' => 1,
            'name' => 'Branch Manager',
            'approval_mode' => $approvalMode,
            'approver_type' => 'role',
            'approver_role_id' => $approverRole->id,
            'branch_id' => $branch->id,
            'is_required' => true,
        ]);
        $version->update(['status' => 'published', 'published_by' => $creator->id, 'published_at' => now()]);

        return $version;
    }

    public function test_submission_snapshots_serial_approvers_and_completes_after_each_decision(): void
    {
        $branch = Branch::create(['code' => 'TST', 'name' => 'Test Branch']);
        $currency = Currency::create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 0]);
        $submitter = $this->actor('submitter@example.test', ['workflow.requests.submit']);
        $approverRole = Role::create(['code' => 'BRANCH_APPROVER', 'name' => 'Branch Approver']);
        $approverRole->permissions()->attach(Permission::firstOrCreate(
            ['code' => 'workflow.requests.decide'],
            ['name' => 'Decide approval', 'module' => 'workflow'],
        ));
        $first = User::create(['name' => 'First Approver', 'email' => 'first.approver@example.test', 'password' => 'StrongPassword!123']);
        $second = User::create(['name' => 'Second Approver', 'email' => 'second.approver@example.test', 'password' => 'StrongPassword!123']);
        $first->roles()->attach($approverRole, ['assigned_at' => now()]);
        $second->roles()->attach($approverRole, ['assigned_at' => now()]);
        foreach ([$submitter, $first, $second] as $user) {
            $user->branchAccess()->attach($branch);
        }
        $version = $this->workflow($branch, $approverRole);

        $payload = [
            'document_type' => 'test_sales_order',
            'document_id' => 'SO-1001',
            'branch_id' => $branch->id,
            'amount' => '1250000.0000',
            'currency_id' => $currency->id,
            'document_hash' => hash('sha256', 'sales-order-snapshot-v1'),
        ];

        $submitted = $this->actingAs($submitter, 'web')
            ->withHeader('Idempotency-Key', 'approval-submit-1001')
            ->postJson('/api/v1/workflow/approval-requests', $payload)
            ->assertCreated();

        $requestId = $submitted->json('data.approval_request.id');
        $this->assertDatabaseHas('approval_requests', [
            'id' => $requestId,
            'workflow_version_id' => $version->id,
            'status' => 'pending_approval',
        ]);
        $this->assertDatabaseHas('approval_request_steps', [
            'approval_request_id' => $requestId,
            'approver_user_id' => $first->id,
            'status' => 'pending',
        ]);
        $this->assertDatabaseHas('approval_request_steps', [
            'approval_request_id' => $requestId,
            'approver_user_id' => $second->id,
            'status' => 'waiting',
        ]);

        $this->app['auth']->forgetGuards();
        $this->actingAs($first, 'web')
            ->postJson("/api/v1/workflow/approval-requests/{$requestId}/approve", ['comment' => 'Checked'])
            ->assertOk()
            ->assertJsonPath('data.approval_request.status', 'pending_approval');

        $this->assertDatabaseHas('approval_request_steps', [
            'approval_request_id' => $requestId,
            'approver_user_id' => $second->id,
            'status' => 'pending',
        ]);

        $this->app['auth']->forgetGuards();
        $this->actingAs($second, 'web')
            ->postJson("/api/v1/workflow/approval-requests/{$requestId}/approve", ['comment' => 'Approved'])
            ->assertOk()
            ->assertJsonPath('data.approval_request.status', 'approved');

        $this->assertDatabaseCount('approval_actions', 2);
        $this->assertDatabaseHas('approval_requests', ['id' => $requestId, 'status' => 'approved']);
    }

    public function test_parallel_step_waits_for_every_assigned_approver(): void
    {
        $branch = Branch::create(['code' => 'PAR', 'name' => 'Parallel Branch']);
        $currency = Currency::create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 0]);
        $submitter = $this->actor('parallel.submitter@example.test', ['workflow.requests.submit']);
        $approverRole = Role::create(['code' => 'PARALLEL_APPROVER', 'name' => 'Parallel Approver']);
        $approverRole->permissions()->attach(Permission::firstOrCreate(
            ['code' => 'workflow.requests.decide'],
            ['name' => 'Decide approval', 'module' => 'workflow'],
        ));
        $first = User::create(['name' => 'Parallel One', 'email' => 'parallel.one@example.test', 'password' => 'StrongPassword!123']);
        $second = User::create(['name' => 'Parallel Two', 'email' => 'parallel.two@example.test', 'password' => 'StrongPassword!123']);
        $first->roles()->attach($approverRole, ['assigned_at' => now()]);
        $second->roles()->attach($approverRole, ['assigned_at' => now()]);
        foreach ([$submitter, $first, $second] as $user) {
            $user->branchAccess()->attach($branch);
        }
        $this->workflow($branch, $approverRole, 'parallel');

        $submitted = $this->actingAs($submitter, 'web')
            ->withHeader('Idempotency-Key', 'approval-parallel-0001')
            ->postJson('/api/v1/workflow/approval-requests', [
                'document_type' => 'test_sales_order',
                'document_id' => 'SO-PAR-1',
                'branch_id' => $branch->id,
                'amount' => '900.0000',
                'currency_id' => $currency->id,
                'document_hash' => hash('sha256', 'parallel-doc'),
            ])->assertCreated();
        $requestId = $submitted->json('data.approval_request.id');

        $this->assertDatabaseHas('approval_request_steps', [
            'approval_request_id' => $requestId,
            'approver_user_id' => $first->id,
            'status' => 'pending',
        ]);
        $this->assertDatabaseHas('approval_request_steps', [
            'approval_request_id' => $requestId,
            'approver_user_id' => $second->id,
            'status' => 'pending',
        ]);

        $this->app['auth']->forgetGuards();
        $this->actingAs($first, 'web')
            ->postJson("/api/v1/workflow/approval-requests/{$requestId}/approve", ['comment' => 'First parallel approval'])
            ->assertOk()
            ->assertJsonPath('data.approval_request.status', 'pending_approval');

        $this->app['auth']->forgetGuards();
        $this->actingAs($second, 'web')
            ->postJson("/api/v1/workflow/approval-requests/{$requestId}/approve", ['comment' => 'Second parallel approval'])
            ->assertOk()
            ->assertJsonPath('data.approval_request.status', 'approved');
    }

    public function test_purchase_invoice_requires_matching_and_uses_configured_workflow_before_ap_approval(): void
    {
        $branch = Branch::create(['code' => 'PIWF', 'name' => 'Invoice Workflow Branch']);
        $currency = Currency::create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 0]);
        $submitter = $this->actor('invoice.submitter@example.test', ['workflow.requests.submit']);
        $approverRole = Role::create(['code' => 'INVOICE_APPROVER', 'name' => 'Invoice Approver']);
        $approverRole->permissions()->attach(Permission::firstOrCreate(
            ['code' => 'workflow.requests.decide'],
            ['name' => 'Decide approval', 'module' => 'workflow'],
        ));
        $approver = User::create(['name' => 'Invoice Approver', 'email' => 'invoice.approver@example.test', 'password' => 'StrongPassword!123']);
        $approver->roles()->attach($approverRole, ['assigned_at' => now()]);
        $submitter->branchAccess()->attach($branch);
        $approver->branchAccess()->attach($branch);

        $unit = Unit::create(['code' => 'PIWF-PC', 'name' => 'Pieces', 'unit_type' => 'quantity', 'decimal_places' => 0]);
        $category = ProductCategory::create(['code' => 'PIWF-CAT', 'name' => 'Invoice Workflow']);
        $product = Product::create([
            'public_id' => (string) Str::uuid(), 'code' => 'PIWF-PROD', 'name' => 'Invoice Workflow Product',
            'category_id' => $category->id, 'product_type' => 'stock', 'base_unit_id' => $unit->id,
            'tracking_type' => 'none', 'is_stock_item' => true, 'is_purchasable' => true, 'is_sellable' => true,
        ]);
        $supplierGroup = SupplierGroup::create(['code' => 'PIWF-SG', 'name' => 'Invoice Workflow Suppliers']);
        $supplier = Supplier::create(['code' => 'PIWF-SUP', 'name' => 'Invoice Workflow Supplier', 'supplier_group_id' => $supplierGroup->id]);
        $invoice = PurchaseInvoice::create([
            'document_no' => 'PIWF-0001', 'branch_id' => $branch->id, 'supplier_id' => $supplier->id,
            'supplier_invoice_no' => 'SUP-PIWF-0001', 'invoice_date' => '2026-12-14', 'due_date' => '2027-01-14',
            'currency_id' => $currency->id, 'exchange_rate' => '1.00000000', 'status' => 'draft',
            'matching_status' => 'matched', 'subtotal' => '125.0000', 'tax_total' => '0.0000',
            'grand_total' => '125.0000', 'created_by' => $submitter->id,
        ]);
        $invoice->items()->create([
            'line_no' => 1, 'product_id' => $product->id, 'unit_id' => $unit->id,
            'qty' => '5.000000', 'unit_price' => '25.0000', 'line_total' => '125.0000',
        ]);
        $this->workflow($branch, $approverRole, 'serial', 'purchase_invoice');

        $submitted = $this->actingAs($submitter, 'web')
            ->withHeader('Idempotency-Key', 'approval-purchase-invoice-0001')
            ->postJson('/api/v1/workflow/approval-requests', [
                'document_type' => 'purchase_invoice', 'document_id' => (string) $invoice->id,
                'branch_id' => $branch->id, 'amount' => '125.0000', 'currency_id' => $currency->id,
            ])->assertCreated()->assertJsonPath('data.approval_request.document_type', 'purchase_invoice');

        $requestId = $submitted->json('data.approval_request.id');
        $this->assertDatabaseHas('purchase_invoices', ['id' => $invoice->id, 'status' => 'pending_approval']);

        $this->app['auth']->forgetGuards();
        $this->actingAs($approver, 'web')
            ->postJson("/api/v1/workflow/approval-requests/{$requestId}/approve", ['comment' => 'Invoice verified'])
            ->assertOk()->assertJsonPath('data.approval_request.status', 'approved');

        $this->assertDatabaseHas('purchase_invoices', ['id' => $invoice->id, 'status' => 'approved', 'journal_entry_id' => null]);
    }

    public function test_purchase_invoice_changes_after_submission_invalidate_approval_snapshot(): void
    {
        $branch = Branch::create(['code' => 'PIIV', 'name' => 'Invoice Invalidation Branch']);
        $currency = Currency::create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 0]);
        $submitter = $this->actor('invoice.invalidate.submitter@example.test', ['workflow.requests.submit']);
        $approverRole = Role::create(['code' => 'INVOICE_INVALIDATE_APPROVER', 'name' => 'Invoice Invalidation Approver']);
        $approverRole->permissions()->attach(Permission::firstOrCreate(
            ['code' => 'workflow.requests.decide'],
            ['name' => 'Decide approval', 'module' => 'workflow'],
        ));
        $approver = User::create(['name' => 'Invoice Invalidation Approver', 'email' => 'invoice.invalidate.approver@example.test', 'password' => 'StrongPassword!123']);
        $approver->roles()->attach($approverRole, ['assigned_at' => now()]);
        $submitter->branchAccess()->attach($branch);
        $approver->branchAccess()->attach($branch);
        $supplierGroup = SupplierGroup::create(['code' => 'PIIV-SG', 'name' => 'Invoice Invalidation Suppliers']);
        $supplier = Supplier::create(['code' => 'PIIV-SUP', 'name' => 'Invoice Invalidation Supplier', 'supplier_group_id' => $supplierGroup->id]);
        $invoice = PurchaseInvoice::create([
            'document_no' => 'PIIV-0001', 'branch_id' => $branch->id, 'supplier_id' => $supplier->id,
            'supplier_invoice_no' => 'SUP-PIIV-0001', 'invoice_date' => '2026-12-14',
            'currency_id' => $currency->id, 'exchange_rate' => '1.00000000', 'status' => 'draft',
            'matching_status' => 'matched', 'subtotal' => '100.0000', 'tax_total' => '0.0000',
            'grand_total' => '100.0000', 'created_by' => $submitter->id,
        ]);
        $this->workflow($branch, $approverRole, 'serial', 'purchase_invoice');
        $submitted = $this->actingAs($submitter, 'web')
            ->withHeader('Idempotency-Key', 'approval-purchase-invoice-invalidate')
            ->postJson('/api/v1/workflow/approval-requests', [
                'document_type' => 'purchase_invoice', 'document_id' => (string) $invoice->id,
                'branch_id' => $branch->id, 'amount' => '100.0000', 'currency_id' => $currency->id,
            ])->assertCreated();
        $requestId = $submitted->json('data.approval_request.id');

        $invoice->update(['supplier_invoice_no' => 'SUP-PIIV-CHANGED']);
        $this->app['auth']->forgetGuards();
        $this->actingAs($approver, 'web')
            ->postJson("/api/v1/workflow/approval-requests/{$requestId}/approve", ['comment' => 'Review'])
            ->assertStatus(409);

        $this->assertDatabaseHas('approval_requests', ['id' => $requestId, 'status' => 'invalidated']);
        $this->assertDatabaseHas('purchase_invoices', ['id' => $invoice->id, 'status' => 'approval_invalidated']);
    }

    public function test_purchase_invoice_with_matching_exception_cannot_enter_ap_approval_workflow(): void
    {
        $branch = Branch::create(['code' => 'PIEX', 'name' => 'Invoice Exception Branch']);
        $currency = Currency::create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 0]);
        $submitter = $this->actor('invoice.exception.submitter@example.test', ['workflow.requests.submit']);
        $supplierGroup = SupplierGroup::create(['code' => 'PIEX-SG', 'name' => 'Exception Suppliers']);
        $supplier = Supplier::create(['code' => 'PIEX-SUP', 'name' => 'Exception Supplier', 'supplier_group_id' => $supplierGroup->id]);
        $invoice = PurchaseInvoice::create([
            'document_no' => 'PIEX-0001', 'branch_id' => $branch->id, 'supplier_id' => $supplier->id,
            'supplier_invoice_no' => 'SUP-PIEX-0001', 'invoice_date' => '2026-12-14',
            'currency_id' => $currency->id, 'exchange_rate' => '1.00000000', 'status' => 'draft',
            'matching_status' => 'exception', 'subtotal' => '100.0000', 'tax_total' => '0.0000',
            'grand_total' => '100.0000', 'created_by' => $submitter->id,
        ]);
        $submitter->branchAccess()->attach($branch);

        $this->actingAs($submitter, 'web')
            ->withHeader('Idempotency-Key', 'approval-purchase-invoice-exception')
            ->postJson('/api/v1/workflow/approval-requests', [
                'document_type' => 'purchase_invoice', 'document_id' => (string) $invoice->id,
                'branch_id' => $branch->id, 'amount' => '100.0000', 'currency_id' => $currency->id,
            ])->assertStatus(409);

        $this->assertDatabaseCount('approval_requests', 0);
        $this->assertDatabaseHas('purchase_invoices', ['id' => $invoice->id, 'status' => 'draft']);
    }

    public function test_published_workflow_versions_and_steps_are_immutable(): void
    {
        $branch = Branch::create(['code' => 'IMM', 'name' => 'Immutable Branch']);
        $approverRole = Role::create(['code' => 'IMMUTABLE_APPROVER', 'name' => 'Immutable Approver']);
        $version = $this->workflow($branch, $approverRole);

        try {
            $version->update(['status' => 'draft']);
            $this->fail('Published workflow version mutation should be blocked.');
        } catch (\LogicException $exception) {
            $this->assertStringContainsString('immutable', $exception->getMessage());
        }

        $step = $version->steps()->firstOrFail();
        try {
            $step->update(['name' => 'Changed after publish']);
            $this->fail('Published workflow step mutation should be blocked.');
        } catch (\LogicException $exception) {
            $this->assertStringContainsString('immutable', $exception->getMessage());
        }
    }

    public function test_request_changes_creates_revision_state_and_resubmit_uses_new_request_snapshot(): void
    {
        $branch = Branch::create(['code' => 'REV', 'name' => 'Revision Branch']);
        $currency = Currency::create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 0]);
        $submitter = $this->actor('revision.submitter@example.test', ['workflow.requests.submit']);
        $approverRole = Role::create(['code' => 'REVISION_APPROVER', 'name' => 'Revision Approver']);
        $approverRole->permissions()->attach(Permission::firstOrCreate(
            ['code' => 'workflow.requests.decide'],
            ['name' => 'Decide approval', 'module' => 'workflow'],
        ));
        $approver = User::create(['name' => 'Approver', 'email' => 'revision.approver@example.test', 'password' => 'StrongPassword!123']);
        $approver->roles()->attach($approverRole, ['assigned_at' => now()]);
        $submitter->branchAccess()->attach($branch);
        $approver->branchAccess()->attach($branch);
        $this->workflow($branch, $approverRole);

        $payload = [
            'document_type' => 'test_sales_order',
            'document_id' => 'SO-REV-1',
            'branch_id' => $branch->id,
            'amount' => '500.0000',
            'currency_id' => $currency->id,
            'document_hash' => hash('sha256', 'before-revision'),
        ];

        $first = $this->actingAs($submitter, 'web')
            ->withHeader('Idempotency-Key', 'approval-revision-0001')
            ->postJson('/api/v1/workflow/approval-requests', $payload)
            ->assertCreated();
        $firstId = $first->json('data.approval_request.id');

        $this->app['auth']->forgetGuards();
        $this->actingAs($approver, 'web')
            ->postJson("/api/v1/workflow/approval-requests/{$firstId}/request-changes", ['comment' => 'Please correct the document.'])
            ->assertOk()
            ->assertJsonPath('data.approval_request.status', 'revision_required');

        $payload['document_hash'] = hash('sha256', 'after-revision');
        $this->app['auth']->forgetGuards();
        $resubmitted = $this->actingAs($submitter, 'web')
            ->withHeader('Idempotency-Key', 'approval-revision-0002')
            ->postJson("/api/v1/workflow/approval-requests/{$firstId}/resubmit", ['document_hash' => $payload['document_hash']])
            ->assertCreated();

        $this->assertNotSame($firstId, $resubmitted->json('data.approval_request.id'));
        $this->assertDatabaseHas('approval_requests', ['id' => $firstId, 'status' => 'revision_required']);
        $this->assertDatabaseHas('approval_requests', [
            'id' => $resubmitted->json('data.approval_request.id'),
            'document_hash' => $payload['document_hash'],
            'status' => 'pending_approval',
        ]);
    }

    public function test_purchase_request_approval_updates_source_status_and_freezes_draft_edits(): void
    {
        $branch = Branch::create(['code' => 'PRWF', 'name' => 'Purchase Request Workflow Branch']);
        $currency = Currency::create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 0]);
        \App\Models\CompanyProfile::create(['legal_name' => 'PR Workflow Test Company', 'base_currency_id' => $currency->id]);
        $submitter = $this->actor('pr.workflow.submitter@example.test', ['workflow.requests.submit', 'purchasing.requests.manage']);
        $approverRole = Role::create(['code' => 'PR_WORKFLOW_APPROVER', 'name' => 'Purchase Request Approver']);
        $approverRole->permissions()->attach(Permission::firstOrCreate(
            ['code' => 'workflow.requests.decide'],
            ['name' => 'Decide approval', 'module' => 'workflow'],
        ));
        $approver = User::create([
            'name' => 'Purchase Request Approver',
            'email' => 'pr.workflow.approver@example.test',
            'password' => 'StrongPassword!123',
        ]);
        $approver->roles()->attach($approverRole, ['assigned_at' => now()]);
        foreach ([$submitter, $approver] as $user) {
            $user->branchAccess()->attach($branch);
        }

        $unit = Unit::create(['code' => 'PRWF-PC', 'name' => 'Pieces', 'unit_type' => 'quantity', 'decimal_places' => 0]);
        $category = ProductCategory::create(['code' => 'PRWF-CAT', 'name' => 'Purchase Request Workflow']);
        $product = Product::create([
            'public_id' => (string) Str::uuid(),
            'code' => 'PRWF-PROD',
            'name' => 'Purchase Request Workflow Product',
            'category_id' => $category->id,
            'product_type' => 'stock',
            'base_unit_id' => $unit->id,
            'tracking_type' => 'none',
            'is_stock_item' => true,
            'is_purchasable' => true,
            'is_sellable' => true,
        ]);
        $warehouse = \App\Models\Warehouse::create([
            'branch_id' => $branch->id,
            'code' => 'PRWF-WH',
            'name' => 'Purchase Request Workflow Warehouse',
        ]);
        $purchaseRequest = PurchaseRequest::create([
            'document_no' => 'PRWF-0001',
            'branch_id' => $branch->id,
            'warehouse_id' => $warehouse->id,
            'requested_by' => $submitter->id,
            'request_date' => '2026-12-15',
            'required_date' => '2026-12-20',
            'currency_id' => $currency->id,
            'estimated_total' => '250.0000',
            'status' => 'draft',
            'justification' => 'Test approval lifecycle.',
        ]);
        $purchaseRequest->items()->create([
            'line_no' => 1,
            'product_id' => $product->id,
            'qty' => '10.000000',
            'unit_id' => $unit->id,
            'estimated_price' => '25.0000',
        ]);
        $this->workflow($branch, $approverRole, 'serial', 'purchase_request');

        $submitted = $this->actingAs($submitter, 'web')
            ->withHeader('Idempotency-Key', 'approval-purchase-request-0001')
            ->postJson('/api/v1/workflow/approval-requests', [
                'document_type' => 'purchase_request',
                'document_id' => (string) $purchaseRequest->id,
                'branch_id' => $branch->id,
                'amount' => '250.0000',
                'currency_id' => $currency->id,
            ])->assertCreated()
            ->assertJsonPath('data.approval_request.document_type', 'purchase_request');

        $approvalId = $submitted->json('data.approval_request.id');
        $this->assertDatabaseHas('purchase_requests', [
            'id' => $purchaseRequest->id,
            'status' => 'pending_approval',
        ]);

        $this->app['auth']->forgetGuards();
        $this->actingAs($approver, 'web')
            ->postJson("/api/v1/workflow/approval-requests/{$approvalId}/request-changes", ['comment' => 'Mohon perbarui jumlah kebutuhan.'])
            ->assertOk()
            ->assertJsonPath('data.approval_request.status', 'revision_required');

        $this->assertDatabaseHas('purchase_requests', [
            'id' => $purchaseRequest->id,
            'status' => 'revision_required',
        ]);

        $this->app['auth']->forgetGuards();
        $this->actingAs($submitter, 'web')
            ->withHeader('Idempotency-Key', 'purchase-request-revision-update-001')
            ->putJson("/api/v1/purchasing/purchase-requests/{$purchaseRequest->id}", [
                'branch_id' => $branch->id,
                'warehouse_id' => $warehouse->id,
                'request_date' => '2026-12-15',
                'required_date' => '2026-12-22',
                'justification' => 'Revisi kebutuhan berdasarkan permintaan approver.',
                'items' => [[
                    'product_id' => $product->id,
                    'qty' => '12.000000',
                    'unit_id' => $unit->id,
                    'estimated_price' => '30.0000',
                ]],
            ])->assertOk()
            ->assertJsonPath('data.purchase_request.status', 'revision_required')
            ->assertJsonPath('data.purchase_request.estimated_total', '360.0000');

        $this->app['auth']->forgetGuards();
        $resubmitted = $this->actingAs($submitter, 'web')
            ->withHeader('Idempotency-Key', 'approval-purchase-request-resubmit-001')
            ->postJson("/api/v1/workflow/approval-requests/{$approvalId}/resubmit", [])
            ->assertCreated()
            ->assertJsonPath('data.approval_request.amount', '360.0000');
        $newApprovalId = $resubmitted->json('data.approval_request.id');

        $this->assertDatabaseHas('approval_requests', ['id' => $approvalId, 'status' => 'revision_required']);
        $this->assertDatabaseHas('purchase_requests', ['id' => $purchaseRequest->id, 'status' => 'pending_approval']);

        $this->app['auth']->forgetGuards();
        $this->actingAs($approver, 'web')
            ->postJson("/api/v1/workflow/approval-requests/{$newApprovalId}/approve", ['comment' => 'PR revised and verified'])
            ->assertOk()
            ->assertJsonPath('data.approval_request.status', 'approved');

        $this->assertDatabaseHas('purchase_requests', [
            'id' => $purchaseRequest->id,
            'status' => 'approved',
        ]);
    }


    public function test_purchase_order_can_be_revised_and_resubmitted_after_approval_changes_requested(): void
    {
        $branch = Branch::create(['code' => 'POWF', 'name' => 'Purchase Order Workflow Branch']);
        $currency = Currency::create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 0]);
        $submitter = $this->actor('po.workflow.submitter@example.test', ['workflow.requests.submit', 'purchasing.orders.manage']);
        $approverRole = Role::create(['code' => 'PO_WORKFLOW_APPROVER', 'name' => 'Purchase Order Approver']);
        $approverRole->permissions()->attach(Permission::firstOrCreate(
            ['code' => 'workflow.requests.decide'],
            ['name' => 'Decide approval', 'module' => 'workflow'],
        ));
        $approver = User::create([
            'name' => 'Purchase Order Approver',
            'email' => 'po.workflow.approver@example.test',
            'password' => 'StrongPassword!123',
        ]);
        $approver->roles()->attach($approverRole, ['assigned_at' => now()]);
        foreach ([$submitter, $approver] as $user) {
            $user->branchAccess()->attach($branch);
        }

        $warehouse = Warehouse::create(['branch_id' => $branch->id, 'code' => 'POWF-WH', 'name' => 'PO Workflow Warehouse']);
        $unit = Unit::create(['code' => 'POWF-PC', 'name' => 'Pieces', 'unit_type' => 'quantity', 'decimal_places' => 0]);
        $category = ProductCategory::create(['code' => 'POWF-CAT', 'name' => 'PO Workflow Category']);
        $product = Product::create([
            'public_id' => (string) Str::uuid(), 'code' => 'POWF-PROD', 'name' => 'PO Workflow Product',
            'category_id' => $category->id, 'product_type' => 'stock', 'base_unit_id' => $unit->id,
            'tracking_type' => 'none', 'is_stock_item' => true, 'is_purchasable' => true, 'is_sellable' => true,
        ]);
        $supplierGroup = SupplierGroup::create(['code' => 'POWF-SG', 'name' => 'PO Workflow Supplier Group']);
        $supplier = Supplier::create(['code' => 'POWF-SUP', 'name' => 'PO Workflow Supplier', 'supplier_group_id' => $supplierGroup->id]);
        $order = PurchaseOrder::create([
            'document_no' => 'POWF-0001', 'branch_id' => $branch->id, 'warehouse_id' => $warehouse->id,
            'supplier_id' => $supplier->id, 'order_date' => '2026-12-15', 'expected_date' => '2026-12-25',
            'currency_id' => $currency->id, 'exchange_rate' => '1.00000000', 'status' => 'draft',
            'subtotal' => '250.0000', 'tax_total' => '0.0000', 'grand_total' => '250.0000', 'created_by' => $submitter->id,
        ]);
        $order->items()->create([
            'line_no' => 1, 'product_id' => $product->id, 'qty_ordered' => '10.000000',
            'qty_received' => '0.000000', 'qty_invoiced' => '0.000000', 'unit_id' => $unit->id,
            'unit_price' => '25.0000', 'discount_rate' => '0.0000', 'line_total' => '250.0000',
        ]);
        $this->workflow($branch, $approverRole, 'serial', 'purchase_order');

        $submitted = $this->actingAs($submitter, 'web')
            ->withHeader('Idempotency-Key', 'approval-purchase-order-0001')
            ->postJson('/api/v1/workflow/approval-requests', [
                'document_type' => 'purchase_order', 'document_id' => (string) $order->id,
                'branch_id' => $branch->id, 'amount' => '250.0000', 'currency_id' => $currency->id,
            ])->assertCreated()
            ->assertJsonPath('data.approval_request.document_type', 'purchase_order');
        $approvalId = $submitted->json('data.approval_request.id');
        $this->assertDatabaseHas('purchase_orders', ['id' => $order->id, 'status' => 'pending_approval']);

        $this->app['auth']->forgetGuards();
        $this->actingAs($approver, 'web')
            ->postJson("/api/v1/workflow/approval-requests/{$approvalId}/request-changes", ['comment' => 'Perbarui kuantitas dan harga.'])
            ->assertOk()
            ->assertJsonPath('data.approval_request.status', 'revision_required');
        $this->assertDatabaseHas('purchase_orders', ['id' => $order->id, 'status' => 'revision_required']);

        $this->app['auth']->forgetGuards();
        $this->actingAs($submitter, 'web')
            ->withHeader('Idempotency-Key', 'purchase-order-revision-update-001')
            ->putJson("/api/v1/purchasing/orders/{$order->id}", [
                'branch_id' => $branch->id, 'warehouse_id' => $warehouse->id, 'supplier_id' => $supplier->id,
                'order_date' => '2026-12-15', 'expected_date' => '2026-12-28', 'currency_id' => $currency->id,
                'items' => [[
                    'product_id' => $product->id, 'qty_ordered' => '12.000000', 'unit_id' => $unit->id,
                    'unit_price' => '30.0000', 'discount_rate' => '0.0000',
                ]],
            ])->assertOk()
            ->assertJsonPath('data.purchase_order.status', 'revision_required')
            ->assertJsonPath('data.purchase_order.grand_total', '360.0000');

        $this->app['auth']->forgetGuards();
        $resubmitted = $this->actingAs($submitter, 'web')
            ->withHeader('Idempotency-Key', 'approval-purchase-order-resubmit-001')
            ->postJson("/api/v1/workflow/approval-requests/{$approvalId}/resubmit", [])
            ->assertCreated()
            ->assertJsonPath('data.approval_request.amount', '360.0000');
        $newApprovalId = $resubmitted->json('data.approval_request.id');

        $this->app['auth']->forgetGuards();
        $this->actingAs($approver, 'web')
            ->postJson("/api/v1/workflow/approval-requests/{$newApprovalId}/approve", ['comment' => 'PO revised and verified'])
            ->assertOk()
            ->assertJsonPath('data.approval_request.status', 'approved');
        $this->assertDatabaseHas('purchase_orders', ['id' => $order->id, 'status' => 'approved', 'grand_total' => '360.0000']);
    }

}
