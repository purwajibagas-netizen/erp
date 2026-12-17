<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ApprovalAction;
use App\Models\ApprovalRequest;
use App\Models\ApprovalRequestStep;
use App\Models\OutboxMessage;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\SalesOrder;
use App\Models\User;
use App\Models\WorkflowDefinition;
use App\Models\WorkflowStep;
use App\Models\WorkflowVersion;
use App\Support\DecimalAmount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WorkflowController extends Controller
{
    public function definitions(): JsonResponse
    {
        Gate::authorize('workflow.definitions.view');

        return $this->success(WorkflowDefinition::query()
            ->with(['versions.steps'])
            ->orderBy('document_type')
            ->orderBy('code')
            ->paginate(50));
    }

    public function storeDefinition(Request $request): JsonResponse
    {
        Gate::authorize('workflow.definitions.manage');

        $data = $request->validate([
            'code' => ['required', 'string', 'max:80', 'alpha_dash', 'unique:workflow_definitions,code'],
            'name' => ['required', 'string', 'max:150'],
            'document_type' => ['required', 'string', 'max:100', 'alpha_dash', 'unique:workflow_definitions,document_type'],
            'prevent_self_approval' => ['sometimes', 'boolean'],
            'steps' => ['required', 'array', 'min:1', 'max:50'],
            'steps.*.step_no' => ['required', 'integer', 'min:1', 'distinct'],
            'steps.*.name' => ['required', 'string', 'max:120'],
            'steps.*.approval_mode' => ['required', 'in:serial,parallel'],
            'steps.*.approver_type' => ['required', 'in:role,user'],
            'steps.*.approver_role_id' => ['required_if:steps.*.approver_type,role', 'nullable', 'integer', 'exists:roles,id'],
            'steps.*.approver_user_id' => ['required_if:steps.*.approver_type,user', 'nullable', 'integer', 'exists:users,id'],
            'steps.*.branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'steps.*.currency_id' => ['nullable', 'integer', 'exists:currencies,id'],
            'steps.*.min_amount' => ['nullable', 'numeric', 'min:0', 'decimal:0,4'],
            'steps.*.max_amount' => ['nullable', 'numeric', 'min:0', 'decimal:0,4'],
            'steps.*.is_required' => ['sometimes', 'boolean'],
        ]);

        $definition = DB::transaction(function () use ($data, $request): WorkflowDefinition {
            $definition = WorkflowDefinition::query()->create([
                'code' => $data['code'],
                'name' => $data['name'],
                'document_type' => $data['document_type'],
                'is_active' => true,
            ]);
            $version = $definition->versions()->create([
                'version_no' => 1,
                'status' => 'draft',
                'prevent_self_approval' => $data['prevent_self_approval'] ?? true,
                'created_by' => $request->user()->id,
            ]);
            $this->storeSteps($version, $data['steps']);

            return $definition->load('versions.steps');
        });

        return $this->success(['workflow_definition' => $definition], 201);
    }

    public function createVersion(Request $request, WorkflowDefinition $workflowDefinition): JsonResponse
    {
        Gate::authorize('workflow.definitions.manage');

        $data = $request->validate([
            'prevent_self_approval' => ['sometimes', 'boolean'],
            'steps' => ['required', 'array', 'min:1', 'max:50'],
            'steps.*.step_no' => ['required', 'integer', 'min:1', 'distinct'],
            'steps.*.name' => ['required', 'string', 'max:120'],
            'steps.*.approval_mode' => ['required', 'in:serial,parallel'],
            'steps.*.approver_type' => ['required', 'in:role,user'],
            'steps.*.approver_role_id' => ['required_if:steps.*.approver_type,role', 'nullable', 'integer', 'exists:roles,id'],
            'steps.*.approver_user_id' => ['required_if:steps.*.approver_type,user', 'nullable', 'integer', 'exists:users,id'],
            'steps.*.branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'steps.*.currency_id' => ['nullable', 'integer', 'exists:currencies,id'],
            'steps.*.min_amount' => ['nullable', 'numeric', 'min:0', 'decimal:0,4'],
            'steps.*.max_amount' => ['nullable', 'numeric', 'min:0', 'decimal:0,4'],
            'steps.*.is_required' => ['sometimes', 'boolean'],
        ]);

        $version = DB::transaction(function () use ($workflowDefinition, $data, $request): WorkflowVersion {
            $definition = WorkflowDefinition::query()->lockForUpdate()->findOrFail($workflowDefinition->id);
            $next = ((int) $definition->versions()->max('version_no')) + 1;
            $version = $definition->versions()->create([
                'version_no' => $next,
                'status' => 'draft',
                'prevent_self_approval' => $data['prevent_self_approval'] ?? true,
                'created_by' => $request->user()->id,
            ]);
            $this->storeSteps($version, $data['steps']);

            return $version->load('steps');
        });

        return $this->success(['workflow_version' => $version], 201);
    }

    public function publishVersion(Request $request, WorkflowVersion $workflowVersion): JsonResponse
    {
        Gate::authorize('workflow.definitions.manage');

        $version = DB::transaction(function () use ($request, $workflowVersion): WorkflowVersion {
            $version = WorkflowVersion::query()->lockForUpdate()->with('steps')->findOrFail($workflowVersion->id);
            if ($version->status !== 'draft') {
                abort(409, 'Hanya workflow version berstatus draft yang dapat dipublikasikan.');
            }
            if ($version->steps->isEmpty()) {
                throw ValidationException::withMessages(['steps' => 'Workflow harus memiliki minimal satu step.']);
            }

            foreach ($version->steps as $step) {
                if ($step->min_amount !== null && $step->max_amount !== null && DecimalAmount::compareAmounts($step->min_amount, $step->max_amount) > 0) {
                    throw ValidationException::withMessages(['steps' => "Batas nominal step {$step->step_no} tidak valid."]);
                }
            }

            $version->update([
                'status' => 'published',
                'published_by' => $request->user()->id,
                'published_at' => now(),
            ]);

            return $version->fresh('steps');
        });

        return $this->success(['workflow_version' => $version]);
    }

    public function submit(Request $request): JsonResponse
    {
        Gate::authorize('workflow.requests.submit');

        $data = $request->validate([
            'document_type' => ['required', 'string', 'max:100'],
            'document_id' => ['required', 'string', 'max:100'],
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'amount' => ['required', 'numeric', 'min:0', 'decimal:0,4'],
            'currency_id' => ['required', 'integer', 'exists:currencies,id'],
            'document_hash' => ['sometimes', 'string', 'size:64', 'regex:/^[a-f0-9]{64}$/i'],
        ]);

        abort_unless($request->user()->canAccessBranch((int) $data['branch_id']), 403);
        if (! in_array($data['document_type'], ['sales_order', 'purchase_order', 'purchase_request', 'purchase_invoice'], true) && empty($data['document_hash'])) {
            throw ValidationException::withMessages(['document_hash' => 'document_hash wajib untuk dokumen yang belum memiliki source adapter.']);
        }

        $approval = DB::transaction(function () use ($request, $data): ApprovalRequest {
            $source = $this->lockAndValidateOrderSource($data);
            $documentHash = $source ? $this->orderSourceHash($source) : strtolower($data['document_hash']);
            if ($source) {
                abort_unless((int) $source->branch_id === (int) $data['branch_id'], 422, 'Branch dokumen tidak cocok dengan permintaan approval.');
                abort_unless((int) $source->currency_id === (int) $data['currency_id'], 422, 'Mata uang dokumen tidak cocok dengan permintaan approval.');
                $sourceAmount = $source instanceof PurchaseRequest ? $source->estimated_total : $source->grand_total;
                abort_unless(DecimalAmount::compareAmounts($sourceAmount, $data['amount']) === 0, 422, 'Nominal dokumen tidak cocok dengan permintaan approval.');
            }
            $definition = WorkflowDefinition::query()
                ->where('document_type', $data['document_type'])
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if (! $definition) {
                throw ValidationException::withMessages(['document_type' => 'Workflow aktif untuk jenis dokumen ini belum tersedia.']);
            }

            $existing = ApprovalRequest::query()
                ->where('document_type', $data['document_type'])
                ->where('document_id', $data['document_id'])
                ->whereIn('status', ['pending_approval'])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                abort(409, 'Dokumen sudah memiliki approval request yang sedang berjalan.');
            }

            $version = $definition->versions()->where('status', 'published')->orderByDesc('version_no')->with('steps')->first();
            if (! $version) {
                throw ValidationException::withMessages(['workflow' => 'Belum ada workflow version yang dipublikasikan.']);
            }

            $configuredSteps = $version->steps->filter(function (WorkflowStep $step) use ($data): bool {
                return ($step->branch_id === null || (int) $step->branch_id === (int) $data['branch_id'])
                    && ($step->currency_id === null || (int) $step->currency_id === (int) $data['currency_id'])
                    && ($step->min_amount === null || DecimalAmount::compareAmounts($data['amount'], $step->min_amount) >= 0)
                    && ($step->max_amount === null || DecimalAmount::compareAmounts($data['amount'], $step->max_amount) <= 0);
            })->sortBy('step_no')->values();

            $resolved = [];
            foreach ($configuredSteps as $step) {
                $users = $this->resolveApprovers($step, (int) $data['branch_id']);
                if ($users->isEmpty()) {
                    if ($step->is_required) {
                        throw ValidationException::withMessages(['workflow' => "Approver untuk step {$step->step_no} tidak ditemukan dalam scope cabang."]);
                    }

                    continue;
                }

                $users = $users->reject(fn (User $user): bool => $version->prevent_self_approval && (int) $user->id === (int) $request->user()->id)->values();
                if ($users->isEmpty() && $step->is_required) {
                    throw ValidationException::withMessages(['workflow' => "Segregation of duties membuat step {$step->step_no} tidak memiliki approver yang memenuhi syarat."]);
                }
                foreach ($users as $index => $user) {
                    $resolved[] = [
                        'step_no' => $step->step_no,
                        'step_name' => $step->name,
                        'approval_mode' => $step->approval_mode,
                        'approver_user_id' => $user->id,
                        'approver_source_type' => $step->approver_type,
                        'approver_source_id' => $step->approver_type === 'role' ? $step->approver_role_id : $step->approver_user_id,
                        'sequence' => $index,
                    ];
                }
            }

            if ($resolved === []) {
                throw ValidationException::withMessages(['workflow' => 'Tidak ada approval step yang cocok dengan cabang, nominal, dan mata uang dokumen.']);
            }

            $approval = ApprovalRequest::query()->create([
                'document_type' => $data['document_type'],
                'document_id' => $data['document_id'],
                'branch_id' => $data['branch_id'],
                'amount' => $data['amount'],
                'currency_id' => $data['currency_id'],
                'workflow_version_id' => $version->id,
                'submitted_by' => $request->user()->id,
                'document_hash' => $documentHash,
                'status' => 'pending_approval',
                'submitted_at' => now(),
            ]);

            $firstStep = collect($resolved)->min('step_no');
            $firstSequence = collect($resolved)->where('step_no', $firstStep)->min('sequence');
            foreach ($resolved as $row) {
                $approval->steps()->create([
                    'step_no' => $row['step_no'],
                    'step_name' => $row['step_name'],
                    'approval_mode' => $row['approval_mode'],
                    'approver_user_id' => $row['approver_user_id'],
                    'approver_source_type' => $row['approver_source_type'],
                    'approver_source_id' => $row['approver_source_id'],
                    'status' => $row['step_no'] === $firstStep && ($row['approval_mode'] === 'parallel' || $row['sequence'] === $firstSequence) ? 'pending' : 'waiting',
                ]);
            }

            if ($source) {
                $source->status = 'pending_approval';
                $source->save();
            }

            OutboxMessage::query()->create([
                'event_id' => (string) Str::uuid(),
                'event_type' => 'ApprovalRequestSubmitted',
                'aggregate_type' => 'approval_request',
                'aggregate_id' => (string) $approval->id,
                'payload' => [
                    'approval_request_id' => $approval->id,
                    'document_type' => $approval->document_type,
                    'document_id' => $approval->document_id,
                    'branch_id' => $approval->branch_id,
                    'submitted_by' => $approval->submitted_by,
                ],
                'occurred_at' => now(),
                'available_at' => now(),
            ]);

            return $approval->load(['steps.approver', 'actions']);
        }, 3);

        return $this->success(['approval_request' => $approval], 201);
    }

    public function resubmit(Request $request, ApprovalRequest $approvalRequest): JsonResponse
    {
        Gate::authorize('workflow.requests.submit');
        abort_unless((int) $approvalRequest->submitted_by === (int) $request->user()->id, 403);
        abort_unless($approvalRequest->status === 'revision_required', 409, 'Hanya dokumen yang meminta revisi dapat diajukan ulang.');

        $source = match ($approvalRequest->document_type) {
            'sales_order' => SalesOrder::query()->findOrFail((int) $approvalRequest->document_id),
            'purchase_order' => PurchaseOrder::query()->findOrFail((int) $approvalRequest->document_id),
            'purchase_request' => PurchaseRequest::query()->findOrFail((int) $approvalRequest->document_id),
            'purchase_invoice' => PurchaseInvoice::query()->findOrFail((int) $approvalRequest->document_id),
            default => null,
        };
        $request->merge([
            'document_type' => $approvalRequest->document_type,
            'document_id' => $approvalRequest->document_id,
            'branch_id' => $source?->branch_id ?? $approvalRequest->branch_id,
            'amount' => $source
                ? ($source instanceof PurchaseRequest ? $source->estimated_total : $source->grand_total)
                : $approvalRequest->amount,
            'currency_id' => $source?->currency_id ?? $approvalRequest->currency_id,
        ]);

        return $this->submit($request);
    }

    public function inbox(Request $request): JsonResponse
    {
        Gate::authorize('workflow.requests.inbox');

        $query = ApprovalRequestStep::query()
            ->with(['approvalRequest.steps', 'approvalRequest.actions'])
            ->where('approver_user_id', $request->user()->id)
            ->where('status', 'pending')
            ->whereHas('approvalRequest', fn ($builder) => $builder->where('status', 'pending_approval'))
            ->orderBy('created_at');

        return $this->success($query->paginate(50));
    }

    public function approve(Request $request, ApprovalRequest $approvalRequest): JsonResponse
    {
        return $this->decide($request, $approvalRequest, 'approve');
    }

    public function reject(Request $request, ApprovalRequest $approvalRequest): JsonResponse
    {
        return $this->decide($request, $approvalRequest, 'reject');
    }

    public function requestChanges(Request $request, ApprovalRequest $approvalRequest): JsonResponse
    {
        return $this->decide($request, $approvalRequest, 'request_changes');
    }

    private function decide(Request $request, ApprovalRequest $approvalRequest, string $decision): JsonResponse
    {
        Gate::authorize('workflow.requests.decide');
        $data = $request->validate(['comment' => [$decision === 'approve' ? 'nullable' : 'required', 'string', 'max:4000']]);

        $updated = DB::transaction(function () use ($request, $approvalRequest, $decision, $data): ?ApprovalRequest {
            // Lock source first to keep the lock order consistent with submission (source -> approval request).
            $approvalReference = ApprovalRequest::query()->findOrFail($approvalRequest->id);
            $source = $this->lockOrderSourceForApproval($approvalReference);
            $approval = ApprovalRequest::query()->lockForUpdate()->findOrFail($approvalRequest->id);
            abort_unless($approval->status === 'pending_approval', 409, 'Approval request tidak lagi menunggu keputusan.');
            if ($source && ! hash_equals($approval->document_hash, $this->orderSourceHash($source))) {
                $approval->update(['status' => 'invalidated', 'completed_at' => now()]);
                $source->status = 'approval_invalidated';
                $source->save();
                OutboxMessage::query()->create([
                    'event_id' => (string) Str::uuid(),
                    'event_type' => 'ApprovalRequestInvalidated',
                    'aggregate_type' => 'approval_request',
                    'aggregate_id' => (string) $approval->id,
                    'payload' => ['approval_request_id' => $approval->id, 'document_type' => $approval->document_type, 'document_id' => $approval->document_id],
                    'occurred_at' => now(),
                    'available_at' => now(),
                ]);

                return null;
            }

            $step = ApprovalRequestStep::query()
                ->where('approval_request_id', $approval->id)
                ->where('approver_user_id', $request->user()->id)
                ->where('status', 'pending')
                ->lockForUpdate()
                ->first();

            abort_unless($step, 403, 'Tidak ada tugas approval aktif untuk pengguna ini.');

            $step->update(['status' => $decision === 'approve' ? 'approved' : ($decision === 'reject' ? 'rejected' : 'revision_required'), 'acted_at' => now()]);
            ApprovalAction::query()->create([
                'approval_request_id' => $approval->id,
                'approval_request_step_id' => $step->id,
                'actor_id' => $request->user()->id,
                'action' => $decision,
                'comment' => $data['comment'] ?? null,
                'acted_at' => now(),
                'metadata' => ['document_hash' => $approval->document_hash],
            ]);

            OutboxMessage::query()->create([
                'event_id' => (string) Str::uuid(),
                'event_type' => 'ApprovalDecisionRecorded',
                'aggregate_type' => 'approval_request',
                'aggregate_id' => (string) $approval->id,
                'payload' => [
                    'approval_request_id' => $approval->id,
                    'approval_request_step_id' => $step->id,
                    'actor_id' => $request->user()->id,
                    'action' => $decision,
                    'step_no' => $step->step_no,
                ],
                'occurred_at' => now(),
                'available_at' => now(),
            ]);

            if ($decision === 'reject' || $decision === 'request_changes') {
                $nextStatus = $decision === 'reject' ? 'rejected' : 'revision_required';
                $approval->update(['status' => $nextStatus, 'completed_at' => now()]);
                $this->syncOrderSourceStatus($source, $nextStatus);

                return $approval->fresh(['steps.approver', 'actions']);
            }

            $currentStepNo = (int) $step->step_no;
            $sameStep = $approval->steps()->where('step_no', $currentStepNo);
            $pendingOrWaiting = (clone $sameStep)->whereIn('status', ['pending', 'waiting'])->count();

            if ($step->approval_mode === 'serial') {
                $next = (clone $sameStep)->where('status', 'waiting')->orderBy('id')->first();
                if ($next) {
                    $next->update(['status' => 'pending']);
                } elseif ($pendingOrWaiting === 0) {
                    $this->activateNextStep($approval, $currentStepNo);
                }
            } elseif ($pendingOrWaiting === 0) {
                $this->activateNextStep($approval, $currentStepNo);
            }

            $approval->refresh();
            if ($approval->status === 'approved') {
                $this->syncOrderSourceStatus($source, 'approved');
            }

            return $approval->load(['steps.approver', 'actions']);
        }, 3);

        if ($updated === null) {
            return response()->json(['success' => false, 'message' => 'Dokumen berubah setelah diajukan; approval request telah diinvalidasi.'], 409);
        }

        return $this->success(['approval_request' => $updated]);
    }

    private function activateNextStep(ApprovalRequest $approval, int $currentStepNo): void
    {
        $nextStepNo = $approval->steps()->where('step_no', '>', $currentStepNo)->min('step_no');
        if ($nextStepNo === null) {
            $approval->update(['status' => 'approved', 'completed_at' => now()]);

            return;
        }

        $next = $approval->steps()->where('step_no', $nextStepNo);
        $mode = (clone $next)->value('approval_mode');
        if ($mode === 'parallel') {
            $next->where('status', 'waiting')->update(['status' => 'pending']);
        } else {
            $next->where('status', 'waiting')->orderBy('id')->limit(1)->update(['status' => 'pending']);
        }
    }

    private function lockAndValidateOrderSource(array $data): SalesOrder|PurchaseOrder|PurchaseRequest|PurchaseInvoice|null
    {
        if (! in_array($data['document_type'], ['sales_order', 'purchase_order', 'purchase_request', 'purchase_invoice'], true)) {
            return null;
        }

        abort_unless(ctype_digit((string) $data['document_id']), 404, 'Dokumen sumber tidak ditemukan.');
        $source = match ($data['document_type']) {
            'sales_order' => SalesOrder::query()->lockForUpdate()->findOrFail((int) $data['document_id']),
            'purchase_order' => PurchaseOrder::query()->lockForUpdate()->findOrFail((int) $data['document_id']),
            'purchase_invoice' => PurchaseInvoice::query()->lockForUpdate()->findOrFail((int) $data['document_id']),
            default => PurchaseRequest::query()->lockForUpdate()->findOrFail((int) $data['document_id']),
        };

        abort_unless(in_array($source->status, ['draft', 'revision_required', 'approval_invalidated'], true), 409, 'Status dokumen tidak mengizinkan pengajuan approval.');
        if ($source instanceof PurchaseInvoice) {
            abort_unless($source->matching_status === 'matched', 409, 'Purchase Invoice harus lolos Three-Way Matching sebelum diajukan untuk approval AP.');
        }
        $source->setRelation('items', $source->items()->lockForUpdate()->get());
        if ($source instanceof PurchaseInvoice) {
            $this->lockPurchaseInvoiceMatchingAllocations($source);
        }

        return $source;
    }

    private function lockOrderSourceForApproval(ApprovalRequest $approval): SalesOrder|PurchaseOrder|PurchaseRequest|PurchaseInvoice|null
    {
        if ($approval->document_type === 'sales_order') {
            $source = SalesOrder::query()->lockForUpdate()->findOrFail((int) $approval->document_id);
            $source->setRelation('items', $source->items()->lockForUpdate()->get());

            return $source;
        }
        if ($approval->document_type === 'purchase_order') {
            $source = PurchaseOrder::query()->lockForUpdate()->findOrFail((int) $approval->document_id);
            $source->setRelation('items', $source->items()->lockForUpdate()->get());

            return $source;
        }
        if ($approval->document_type === 'purchase_request') {
            $source = PurchaseRequest::query()->lockForUpdate()->findOrFail((int) $approval->document_id);
            $source->setRelation('items', $source->items()->lockForUpdate()->get());

            return $source;
        }
        if ($approval->document_type === 'purchase_invoice') {
            $source = PurchaseInvoice::query()->lockForUpdate()->findOrFail((int) $approval->document_id);
            $source->setRelation('items', $source->items()->lockForUpdate()->get());
            $this->lockPurchaseInvoiceMatchingAllocations($source);

            return $source;
        }

        return null;
    }

    private function lockPurchaseInvoiceMatchingAllocations(PurchaseInvoice $invoice): void
    {
        DB::table('three_way_match_allocations')
            ->whereIn('purchase_invoice_item_id', $invoice->items->pluck('id'))
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id']);
    }

    private function orderSourceHash(SalesOrder|PurchaseOrder|PurchaseRequest|PurchaseInvoice $order): string
    {
        if ($order instanceof PurchaseInvoice) {
            $snapshot = [
                'document_type' => 'purchase_invoice',
                'id' => (int) $order->id,
                'document_no' => $order->document_no,
                'branch_id' => (int) $order->branch_id,
                'supplier_id' => (int) $order->supplier_id,
                'supplier_invoice_no' => $order->supplier_invoice_no,
                'invoice_date' => $order->invoice_date?->format('Y-m-d'),
                'due_date' => $order->due_date?->format('Y-m-d'),
                'currency_id' => (int) $order->currency_id,
                'exchange_rate' => (string) $order->getRawOriginal('exchange_rate'),
                'matching_status' => $order->matching_status,
                'subtotal' => (string) $order->getRawOriginal('subtotal'),
                'tax_total' => (string) $order->getRawOriginal('tax_total'),
                'grand_total' => (string) $order->getRawOriginal('grand_total'),
                'items' => $order->items->map(fn ($item): array => [
                    'line_no' => (int) $item->line_no,
                    'product_id' => (int) $item->product_id,
                    'unit_id' => (int) $item->unit_id,
                    'tax_code_id' => $item->tax_code_id === null ? null : (int) $item->tax_code_id,
                    'qty' => (string) $item->getRawOriginal('qty'),
                    'unit_price' => (string) $item->getRawOriginal('unit_price'),
                    'line_total' => (string) $item->getRawOriginal('line_total'),
                ])->values()->all(),
                'matching_allocations' => DB::table('three_way_match_allocations')
                    ->whereIn('purchase_invoice_item_id', $order->items->pluck('id'))
                    ->orderBy('id')
                    ->get(['id', 'purchase_invoice_item_id', 'purchase_order_item_id', 'goods_receipt_item_id', 'matched_qty', 'matched_amount', 'variance_qty', 'variance_amount', 'result_status'])
                    ->map(fn ($allocation): array => [
                        'id' => (int) $allocation->id,
                        'purchase_invoice_item_id' => (int) $allocation->purchase_invoice_item_id,
                        'purchase_order_item_id' => (int) $allocation->purchase_order_item_id,
                        'goods_receipt_item_id' => (int) $allocation->goods_receipt_item_id,
                        'matched_qty' => (string) $allocation->matched_qty,
                        'matched_amount' => (string) $allocation->matched_amount,
                        'variance_qty' => (string) $allocation->variance_qty,
                        'variance_amount' => (string) $allocation->variance_amount,
                        'result_status' => $allocation->result_status,
                    ])->all(),
            ];

            return hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR));
        }
        if ($order instanceof PurchaseRequest) {
            $snapshot = [
                'document_type' => 'purchase_request',
                'id' => (int) $order->id,
                'document_no' => $order->document_no,
                'branch_id' => (int) $order->branch_id,
                'warehouse_id' => (int) $order->warehouse_id,
                'currency_id' => (int) $order->currency_id,
                'estimated_total' => (string) $order->getRawOriginal('estimated_total'),
                'request_date' => $order->request_date?->format('Y-m-d'),
                'required_date' => $order->required_date?->format('Y-m-d'),
                'items' => $order->items->map(fn ($item): array => [
                    'line_no' => (int) $item->line_no,
                    'product_id' => (int) $item->product_id,
                    'qty' => (string) $item->getRawOriginal('qty'),
                    'unit_id' => (int) $item->unit_id,
                    'estimated_price' => (string) $item->getRawOriginal('estimated_price'),
                ])->values()->all(),
            ];

            return hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR));
        }
        $isSales = $order instanceof SalesOrder;
        $snapshot = [
            'document_type' => $isSales ? 'sales_order' : 'purchase_order',
            'id' => (int) $order->id,
            'document_no' => $order->document_no,
            'branch_id' => (int) $order->branch_id,
            'partner_id' => (int) ($isSales ? $order->customer_id : $order->supplier_id),
            'order_date' => $order->order_date?->format('Y-m-d'),
            'expected_date' => $isSales ? null : $order->expected_date?->format('Y-m-d'),
            'currency_id' => (int) $order->currency_id,
            'exchange_rate' => (string) $order->getRawOriginal('exchange_rate'),
            'subtotal' => (string) $order->getRawOriginal('subtotal'),
            'tax_total' => (string) $order->getRawOriginal('tax_total'),
            'grand_total' => (string) $order->getRawOriginal('grand_total'),
            'items' => $order->items->map(fn ($item): array => [
                'line_no' => (int) $item->line_no,
                'product_id' => (int) $item->product_id,
                'variant_id' => $isSales && $item->variant_id !== null ? (int) $item->variant_id : null,
                'qty_ordered' => (string) $item->getRawOriginal('qty_ordered'),
                'unit_id' => (int) $item->unit_id,
                'unit_price' => (string) $item->getRawOriginal('unit_price'),
                'discount_rate' => (string) $item->getRawOriginal('discount_rate'),
                'line_total' => (string) $item->getRawOriginal('line_total'),
            ])->values()->all(),
        ];

        return hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR));
    }

    private function syncOrderSourceStatus(SalesOrder|PurchaseOrder|PurchaseRequest|PurchaseInvoice|null $source, string $status): void
    {
        if (! $source) {
            return;
        }

        $source->status = $status;
        if ($status === 'approved' && ($source instanceof SalesOrder || $source instanceof PurchaseOrder)) {
            $source->approved_at = now();
        }
        $source->save();
    }

    private function storeSteps(WorkflowVersion $version, array $steps): void
    {
        foreach ($steps as $step) {
            if (($step['min_amount'] ?? null) !== null && ($step['max_amount'] ?? null) !== null && DecimalAmount::compareAmounts($step['min_amount'], $step['max_amount']) > 0) {
                throw ValidationException::withMessages(['steps' => 'min_amount tidak boleh lebih besar dari max_amount.']);
            }
            $isRole = $step['approver_type'] === 'role';
            if ($isRole === ! empty($step['approver_user_id']) || (! $isRole && ! empty($step['approver_role_id']))) {
                throw ValidationException::withMessages(['steps' => 'Isi tepat satu approver sesuai approver_type (role atau user).']);
            }
            $version->steps()->create([
                'step_no' => $step['step_no'],
                'name' => $step['name'],
                'approval_mode' => $step['approval_mode'],
                'approver_type' => $step['approver_type'],
                'approver_role_id' => $isRole ? $step['approver_role_id'] : null,
                'approver_user_id' => $isRole ? null : $step['approver_user_id'],
                'branch_id' => $step['branch_id'] ?? null,
                'currency_id' => $step['currency_id'] ?? null,
                'min_amount' => $step['min_amount'] ?? null,
                'max_amount' => $step['max_amount'] ?? null,
                'is_required' => $step['is_required'] ?? true,
            ]);
        }
    }

    private function resolveApprovers(WorkflowStep $step, int $branchId)
    {
        $query = User::query()->where('is_active', true);
        if ($step->approver_type === 'role') {
            $query->whereHas('roles', fn ($roles) => $roles->where('roles.id', $step->approver_role_id));
        } else {
            $query->whereKey($step->approver_user_id);
        }

        return $query->where(function ($users) use ($branchId): void {
            $users->whereHas('branchAccess', fn ($branches) => $branches->where('branches.id', $branchId))
                ->orWhereHas('roles', fn ($roles) => $roles->where('is_super_admin', true));
        })->orderBy('id')->get();
    }

    private function success(mixed $data, int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $data], $status);
    }
}
