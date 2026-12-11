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
}
