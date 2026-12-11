<?php

namespace Tests\Feature;

use App\Models\ApprovalRequest;
use App\Models\ApprovalRequestStep;
use App\Models\Branch;
use App\Models\OutboxMessage;
use App\Models\User;
use App\Models\WorkflowDefinition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationOutboxConsumerTest extends TestCase
{
    use RefreshDatabase;

    private function workflowVersion(User $creator, string $code): int
    {
        $definition = WorkflowDefinition::create([
            'code' => $code,
            'name' => 'Notification test workflow',
            'document_type' => $code,
            'is_active' => true,
        ]);

        return (int) $definition->versions()->create([
            'version_no' => 1,
            'status' => 'published',
            'prevent_self_approval' => true,
            'created_by' => $creator->id,
            'published_by' => $creator->id,
            'published_at' => now(),
        ])->id;
    }

    public function test_submitted_approval_creates_idempotent_notifications_for_active_pending_approvers(): void
    {
        $branch = Branch::create(['code' => 'NTF', 'name' => 'Notification Branch']);
        $submitter = User::create([
            'name' => 'Submitter',
            'email' => 'notification.submitter@example.test',
            'password' => 'StrongPassword!123',
            'is_active' => true,
        ]);
        $approver = User::create([
            'name' => 'Approver',
            'email' => 'notification.approver@example.test',
            'password' => 'StrongPassword!123',
            'is_active' => true,
        ]);
        $inactiveApprover = User::create([
            'name' => 'Inactive Approver',
            'email' => 'notification.inactive@example.test',
            'password' => 'StrongPassword!123',
            'is_active' => false,
        ]);

        $workflowVersionId = $this->workflowVersion($submitter, 'NOTIFY_SALES_ORDER');

        $approval = ApprovalRequest::create([
            'document_type' => 'sales_order',
            'document_id' => 'SO-NOTIFY-1',
            'branch_id' => $branch->id,
            'amount' => '100.0000',
            'currency_id' => \App\Models\Currency::create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 0])->id,
            'workflow_version_id' => $workflowVersionId,
            'submitted_by' => $submitter->id,
            'document_hash' => hash('sha256', 'notification-test'),
            'status' => 'pending_approval',
            'submitted_at' => now(),
        ]);

        foreach ([$approver, $inactiveApprover] as $user) {
            ApprovalRequestStep::create([
                'approval_request_id' => $approval->id,
                'step_no' => 1,
                'step_name' => 'Approver',
                'approval_mode' => 'parallel',
                'approver_user_id' => $user->id,
                'approver_source_type' => 'user',
                'approver_source_id' => $user->id,
                'status' => 'pending',
            ]);
        }

        $eventId = (string) Str::uuid();
        OutboxMessage::create([
            'event_id' => $eventId,
            'event_type' => 'ApprovalRequestSubmitted',
            'aggregate_type' => 'approval_request',
            'aggregate_id' => (string) $approval->id,
            'payload' => ['approval_request_id' => $approval->id],
            'occurred_at' => now(),
            'available_at' => now(),
            'published_at' => now(),
        ]);

        $this->assertSame(0, Artisan::call('notifications:consume'));
        $this->assertSame(0, Artisan::call('notifications:consume'));

        $this->assertDatabaseCount('user_notifications', 1);
        $this->assertDatabaseHas('user_notifications', [
            'event_id' => $eventId,
            'recipient_user_id' => $approver->id,
            'type' => 'approval_action_required',
            'branch_id' => $branch->id,
        ]);
        $this->assertDatabaseHas('notification_outbox_receipts', ['event_id' => $eventId]);
        $this->assertDatabaseMissing('user_notifications', [
            'event_id' => $eventId,
            'recipient_user_id' => $inactiveApprover->id,
        ]);
    }

    public function test_decision_event_notifies_submitter_and_next_pending_approver(): void
    {
        $branch = Branch::create(['code' => 'NTF2', 'name' => 'Notification Branch 2']);
        $currency = \App\Models\Currency::create(['code' => 'IDR', 'name' => 'Rupiah', 'decimal_places' => 0]);
        $submitter = User::create(['name' => 'Submitter', 'email' => 'notification.submitter2@example.test', 'password' => 'StrongPassword!123', 'is_active' => true]);
        $approver = User::create(['name' => 'Next Approver', 'email' => 'notification.next@example.test', 'password' => 'StrongPassword!123', 'is_active' => true]);
        $workflowVersionId = $this->workflowVersion($submitter, 'NOTIFY_PURCHASE_ORDER');

        $approval = ApprovalRequest::create([
            'document_type' => 'purchase_order',
            'document_id' => 'PO-NOTIFY-2',
            'branch_id' => $branch->id,
            'amount' => '200.0000',
            'currency_id' => $currency->id,
            'workflow_version_id' => $workflowVersionId,
            'submitted_by' => $submitter->id,
            'document_hash' => hash('sha256', 'notification-decision'),
            'status' => 'pending_approval',
            'submitted_at' => now(),
        ]);
        ApprovalRequestStep::create([
            'approval_request_id' => $approval->id,
            'step_no' => 2,
            'step_name' => 'Next approver',
            'approval_mode' => 'serial',
            'approver_user_id' => $approver->id,
            'approver_source_type' => 'user',
            'approver_source_id' => $approver->id,
            'status' => 'pending',
        ]);

        $eventId = (string) Str::uuid();
        OutboxMessage::create([
            'event_id' => $eventId,
            'event_type' => 'ApprovalDecisionRecorded',
            'aggregate_type' => 'approval_request',
            'aggregate_id' => (string) $approval->id,
            'payload' => ['approval_request_id' => $approval->id, 'action' => 'approve', 'step_no' => 1],
            'occurred_at' => now(),
            'available_at' => now(),
            'published_at' => now(),
        ]);

        $this->assertSame(0, Artisan::call('notifications:consume'));
        $this->assertDatabaseCount('user_notifications', 2);
        $this->assertDatabaseHas('user_notifications', [
            'event_id' => $eventId,
            'recipient_user_id' => $submitter->id,
            'type' => 'approval_status_updated',
        ]);
        $this->assertDatabaseHas('user_notifications', [
            'event_id' => $eventId,
            'recipient_user_id' => $approver->id,
            'type' => 'approval_action_required',
        ]);
    }
}
