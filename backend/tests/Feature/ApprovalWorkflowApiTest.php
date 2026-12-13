<?php

namespace Tests\Feature;

use App\Models\ApprovalRequest;
use App\Models\Branch;
use App\Models\Currency;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkflowDefinition;
use App\Models\WorkflowVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    private function workflow(Branch $branch, Role $approverRole, string $approvalMode = 'serial'): WorkflowVersion
    {
        $creator = $this->actor('workflow-admin@example.test', ['workflow.definitions.manage']);
        $definition = WorkflowDefinition::create([
            'code' => 'SALES_ORDER_APPROVAL',
            'name' => 'Sales Order Approval',
            'document_type' => 'test_sales_order',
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

    private function bankTransferWorkflow(Branch $sourceBranch, Role $approverRole, Currency $currency): WorkflowVersion
    {
        $creator = $this->actor('bank-transfer-workflow-admin@example.test', ['workflow.definitions.manage']);
        $definition = WorkflowDefinition::create([
            'code' => 'BANK_TRANSFER_APPROVAL',
            'name' => 'Bank Transfer Approval',
            'document_type' => 'bank_transfer',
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
            'name' => 'Finance Approver',
            'approval_mode' => 'serial',
            'approver_type' => 'role',
            'approver_role_id' => $approverRole->id,
            'branch_id' => $sourceBranch->id,
            'currency_id' => $currency->id,
            'min_amount' => '0.0000',
            'is_required' => true,
        ]);
        $version->update(['status' => 'published', 'published_by' => $creator->id, 'published_at' => now()]);

        return $version;
    }

    private function createBankTransferAccounts(Branch $sourceBranch, Branch $destinationBranch, Currency $currency): array
    {
        $sourceGl = \App\Models\ChartOfAccount::create([
            'account_code' => 'BT-BANK-SOURCE',
            'account_name' => 'Source Bank',
            'account_type' => 'asset',
            'normal_balance' => 'debit',
        ]);
        $destinationGl = \App\Models\ChartOfAccount::create([
            'account_code' => 'BT-BANK-DEST',
            'account_name' => 'Destination Bank',
            'account_type' => 'asset',
            'normal_balance' => 'debit',
        ]);
        $source = \App\Models\CashBankAccount::create([
            'branch_id' => $sourceBranch->id,
            'code' => 'BT-SOURCE',
            'name' => 'Source Bank',
            'account_type' => 'bank',
            'currency_id' => $currency->id,
            'gl_account_id' => $sourceGl->id,
            'is_active' => true,
        ]);
        $destination = \App\Models\CashBankAccount::create([
            'branch_id' => $destinationBranch->id,
            'code' => 'BT-DEST',
            'name' => 'Destination Bank',
            'account_type' => 'bank',
            'currency_id' => $currency->id,
            'gl_account_id' => $destinationGl->id,
            'is_active' => true,
        ]);

        return [$source, $destination];
    }

    public function test_bank_transfer_approval_snapshots_both_branch_scopes_and_requires_approver_access_to_both(): void
    {
        $sourceBranch = Branch::create(['code' => 'BTS', 'name' => 'Transfer Source']);
        $destinationBranch = Branch::create(['code' => 'BTD', 'name' => 'Transfer Destination']);
        $currency = Currency::create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 0]);
        $submitter = $this->actor('bank-transfer-submitter@example.test', ['workflow.requests.submit']);
        $approverRole = Role::create(['code' => 'BT_APPROVER', 'name' => 'Bank Transfer Approver']);
        $approverRole->permissions()->attach(Permission::firstOrCreate(
            ['code' => 'workflow.requests.decide'],
            ['name' => 'Decide approval', 'module' => 'workflow'],
        ));
        $approver = User::create(['name' => 'Bank Transfer Approver', 'email' => 'bank-transfer-approver@example.test', 'password' => 'StrongPassword!123']);
        $approver->roles()->attach($approverRole, ['assigned_at' => now()]);
        $submitter->branchAccess()->attach([$sourceBranch->id, $destinationBranch->id]);
        $approver->branchAccess()->attach([$sourceBranch->id, $destinationBranch->id]);
        $this->bankTransferWorkflow($sourceBranch, $approverRole, $currency);
        [$sourceAccount, $destinationAccount] = $this->createBankTransferAccounts($sourceBranch, $destinationBranch, $currency);
        $transfer = \App\Models\BankTransfer::create([
            'transfer_no' => 'BT-APPROVAL-001',
            'from_account_id' => $sourceAccount->id,
            'to_account_id' => $destinationAccount->id,
            'transfer_date' => '2026-12-13',
            'currency_id' => $currency->id,
            'amount' => '25000000.0000',
            'fee_amount' => '15000.0000',
            'status' => 'draft',
        ]);

        $submitted = $this->actingAs($submitter, 'web')
            ->withHeader('Idempotency-Key', 'bank-transfer-approval-001')
            ->postJson('/api/v1/workflow/approval-requests', [
                'document_type' => 'bank_transfer',
                'document_id' => (string) $transfer->id,
                'branch_id' => $sourceBranch->id,
                'amount' => '25000000.0000',
                'currency_id' => $currency->id,
            ])->assertCreated();

        $requestId = $submitted->json('data.approval_request.id');
        $this->assertDatabaseHas('approval_request_branch_scopes', ['approval_request_id' => $requestId, 'branch_id' => $sourceBranch->id]);
        $this->assertDatabaseHas('approval_request_branch_scopes', ['approval_request_id' => $requestId, 'branch_id' => $destinationBranch->id]);
        $this->assertDatabaseHas('bank_transfers', ['id' => $transfer->id, 'approval_request_id' => $requestId, 'status' => 'pending_approval']);

        $this->app['auth']->forgetGuards();
        $this->actingAs($approver, 'web')
            ->postJson("/api/v1/workflow/approval-requests/{$requestId}/approve", ['comment' => 'Both branches reviewed'])
            ->assertOk()
            ->assertJsonPath('data.approval_request.status', 'approved');

        $this->assertDatabaseHas('bank_transfers', ['id' => $transfer->id, 'status' => 'approved']);
    }

    public function test_bank_transfer_approval_rejects_submitter_without_access_to_destination_branch(): void
    {
        $sourceBranch = Branch::create(['code' => 'BTS2', 'name' => 'Transfer Source 2']);
        $destinationBranch = Branch::create(['code' => 'BTD2', 'name' => 'Transfer Destination 2']);
        $currency = Currency::create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 0]);
        $submitter = $this->actor('bank-transfer-limited@example.test', ['workflow.requests.submit']);
        $approverRole = Role::create(['code' => 'BT_APPROVER2', 'name' => 'Bank Transfer Approver 2']);
        $approverRole->permissions()->attach(Permission::firstOrCreate(
            ['code' => 'workflow.requests.decide'],
            ['name' => 'Decide approval', 'module' => 'workflow'],
        ));
        $approver = User::create(['name' => 'Bank Transfer Approver 2', 'email' => 'bank-transfer-approver2@example.test', 'password' => 'StrongPassword!123']);
        $approver->roles()->attach($approverRole, ['assigned_at' => now()]);
        $submitter->branchAccess()->attach($sourceBranch);
        $approver->branchAccess()->attach([$sourceBranch->id, $destinationBranch->id]);
        $this->bankTransferWorkflow($sourceBranch, $approverRole, $currency);
        [$sourceAccount, $destinationAccount] = $this->createBankTransferAccounts($sourceBranch, $destinationBranch, $currency);
        $transfer = \App\Models\BankTransfer::create([
            'transfer_no' => 'BT-APPROVAL-002',
            'from_account_id' => $sourceAccount->id,
            'to_account_id' => $destinationAccount->id,
            'transfer_date' => '2026-12-13',
            'currency_id' => $currency->id,
            'amount' => '5000000.0000',
            'fee_amount' => '0.0000',
            'status' => 'draft',
        ]);

        $this->actingAs($submitter, 'web')
            ->withHeader('Idempotency-Key', 'bank-transfer-approval-002')
            ->postJson('/api/v1/workflow/approval-requests', [
                'document_type' => 'bank_transfer',
                'document_id' => (string) $transfer->id,
                'branch_id' => $sourceBranch->id,
                'amount' => '5000000.0000',
                'currency_id' => $currency->id,
            ])->assertForbidden();

        $this->assertDatabaseCount('approval_requests', 0);
        $this->assertDatabaseHas('bank_transfers', ['id' => $transfer->id, 'status' => 'draft']);
    }


    public function test_bank_transfer_approval_does_not_resolve_approver_without_access_to_both_branches(): void
    {
        $sourceBranch = Branch::create(['code' => 'BTS3', 'name' => 'Transfer Source 3']);
        $destinationBranch = Branch::create(['code' => 'BTD3', 'name' => 'Transfer Destination 3']);
        $currency = Currency::create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 0]);
        $submitter = $this->actor('bank-transfer-submitter3@example.test', ['workflow.requests.submit']);
        $approverRole = Role::create(['code' => 'BT_APPROVER3', 'name' => 'Bank Transfer Approver 3']);
        $approver = User::create(['name' => 'Branch Limited Approver', 'email' => 'bank-transfer-limited-approver@example.test', 'password' => 'StrongPassword!123']);
        $approver->roles()->attach($approverRole, ['assigned_at' => now()]);
        $submitter->branchAccess()->attach([$sourceBranch->id, $destinationBranch->id]);
        $approver->branchAccess()->attach($sourceBranch);
        $this->bankTransferWorkflow($sourceBranch, $approverRole, $currency);
        [$sourceAccount, $destinationAccount] = $this->createBankTransferAccounts($sourceBranch, $destinationBranch, $currency);
        $transfer = \App\Models\BankTransfer::create([
            'transfer_no' => 'BT-APPROVAL-003',
            'from_account_id' => $sourceAccount->id,
            'to_account_id' => $destinationAccount->id,
            'transfer_date' => '2026-12-13',
            'currency_id' => $currency->id,
            'amount' => '7500000.0000',
            'fee_amount' => '0.0000',
            'status' => 'draft',
        ]);

        $this->actingAs($submitter, 'web')
            ->withHeader('Idempotency-Key', 'bank-transfer-approval-003')
            ->postJson('/api/v1/workflow/approval-requests', [
                'document_type' => 'bank_transfer',
                'document_id' => (string) $transfer->id,
                'branch_id' => $sourceBranch->id,
                'amount' => '7500000.0000',
                'currency_id' => $currency->id,
            ])->assertUnprocessable();

        $this->assertDatabaseCount('approval_requests', 0);
        $this->assertDatabaseHas('bank_transfers', ['id' => $transfer->id, 'status' => 'draft']);
    }

}
