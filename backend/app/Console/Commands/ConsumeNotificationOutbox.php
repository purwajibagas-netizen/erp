<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class ConsumeNotificationOutbox extends Command
{
    protected $signature = 'notifications:consume {--limit=100 : Maximum number of outbox events to consume}';

    protected $description = 'Create durable user notifications from published approval outbox events';

    public function handle(): int
    {
        $limit = max(1, min(1000, (int) $this->option('limit')));
        $ids = DB::table('outbox_messages')
            ->whereNotNull('published_at')
            ->whereIn('event_type', [
                'ApprovalRequestSubmitted',
                'ApprovalDecisionRecorded',
                'ApprovalRequestInvalidated',
            ])
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('notification_outbox_receipts')
                    ->whereColumn('notification_outbox_receipts.event_id', 'outbox_messages.event_id');
            })
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        $processed = 0;
        $failed = 0;

        foreach ($ids as $id) {
            try {
                $wasProcessed = DB::transaction(function () use ($id): bool {
                    $event = DB::table('outbox_messages')
                        ->where('id', $id)
                        ->whereNotNull('published_at')
                        ->lockForUpdate()
                        ->first();

                    if ($event === null) {
                        return false;
                    }

                    if (DB::table('notification_outbox_receipts')->where('event_id', $event->event_id)->exists()) {
                        return false;
                    }

                    $payload = json_decode($event->payload, true, 512, JSON_THROW_ON_ERROR);
                    $approval = DB::table('approval_requests')
                        ->where('id', $payload['approval_request_id'] ?? null)
                        ->first();

                    if ($approval !== null) {
                        $recipients = $this->recipients($event->event_type, $payload, $approval);

                        foreach ($recipients as $recipient) {
                            DB::table('user_notifications')->insertOrIgnore([
                                'event_id' => $event->event_id,
                                'recipient_user_id' => $recipient['user_id'],
                                'branch_id' => $approval->branch_id,
                                'type' => $recipient['type'],
                                'title' => $recipient['title'],
                                'body' => $recipient['body'],
                                'data' => json_encode([
                                    'approval_request_id' => $approval->id,
                                    'document_type' => $approval->document_type,
                                    'document_id' => $approval->document_id,
                                    'status' => $approval->status,
                                    'action' => $payload['action'] ?? null,
                                    'step_no' => $payload['step_no'] ?? null,
                                ], JSON_THROW_ON_ERROR),
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);
                        }
                    }

                    DB::table('notification_outbox_receipts')->insert([
                        'event_id' => $event->event_id,
                        'processed_at' => now(),
                    ]);

                    return true;
                });

                if ($wasProcessed) {
                    $processed++;
                }
            } catch (Throwable $exception) {
                report($exception);
                $failed++;
            }
        }

        $this->info("Notification events processed: {$processed}; failed: {$failed}.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function recipients(string $eventType, array $payload, object $approval): array
    {
        $recipients = [];

        if ($eventType === 'ApprovalRequestSubmitted') {
            $approvers = DB::table('approval_request_steps')
                ->join('users', 'users.id', '=', 'approval_request_steps.approver_user_id')
                ->where('approval_request_steps.approval_request_id', $approval->id)
                ->where('approval_request_steps.status', 'pending')
                ->where('users.is_active', true)
                ->select('users.id')
                ->distinct()
                ->get();

            foreach ($approvers as $approver) {
                $recipients[] = [
                    'user_id' => $approver->id,
                    'type' => 'approval_action_required',
                    'title' => 'Approval baru menunggu tindakan',
                    'body' => "Dokumen {$approval->document_type} #{$approval->document_id} menunggu persetujuan Anda.",
                ];
            }

            return $recipients;
        }

        $submitter = DB::table('users')
            ->where('id', $approval->submitted_by)
            ->where('is_active', true)
            ->value('id');

        if ($submitter !== null) {
            $status = (string) $approval->status;
            $label = match ($status) {
                'approved' => 'disetujui',
                'rejected' => 'ditolak',
                'revision_required' => 'memerlukan revisi',
                'invalidated' => 'dibatalkan karena data sumber berubah',
                default => 'mengalami pembaruan approval',
            };

            $recipients[] = [
                'user_id' => $submitter,
                'type' => 'approval_status_updated',
                'title' => 'Status approval diperbarui',
                'body' => "Dokumen {$approval->document_type} #{$approval->document_id} {$label}.",
            ];
        }

        if ($eventType === 'ApprovalDecisionRecorded' && $approval->status === 'pending_approval') {
            $approvers = DB::table('approval_request_steps')
                ->join('users', 'users.id', '=', 'approval_request_steps.approver_user_id')
                ->where('approval_request_steps.approval_request_id', $approval->id)
                ->where('approval_request_steps.status', 'pending')
                ->where('users.is_active', true)
                ->select('users.id')
                ->distinct()
                ->get();

            foreach ($approvers as $approver) {
                $recipients[] = [
                    'user_id' => $approver->id,
                    'type' => 'approval_action_required',
                    'title' => 'Approval menunggu tindakan Anda',
                    'body' => "Dokumen {$approval->document_type} #{$approval->document_id} kini menunggu persetujuan Anda.",
                ];
            }
        }

        return $recipients;
    }
}
