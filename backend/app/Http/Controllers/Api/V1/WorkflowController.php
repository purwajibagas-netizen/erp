<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ApprovalAction;
use App\Models\ApprovalRequest;
use App\Models\ApprovalRequestStep;
use App\Models\OutboxMessage;
use App\Support\DecimalAmount;
use Illuminate\Support\Str;
use App\Models\Role;
use App\Models\SalesOrder;
use App\Models\PurchaseOrder;
use App\Models\BankTransfer;
use App\Models\CashBankAccount;
use App\Models\User;
use App\Models\WorkflowDefinition;
use App\Models\WorkflowStep;
use App\Models\WorkflowVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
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

        if ($data['document_type'] !== 'bank_transfer') {
            abort_unless($request->user()->canAccessBranch((int) $data['branch_id']), 403);
        }
        if (! in_array($data['document_type'], ['sales_order', 'purchase_order', 'bank_transfer'], true) && empty($data['document_hash'])) {
            throw ValidationException::withMessages(['document_hash' => 'document_hash wajib untuk dokumen yang belum memiliki source adapter.']);
        }

        $approval = DB::transaction(function () use ($request, $data): ApprovalRequest {
            $source = $this->lockAndValidateOrderSource($data);
            $branchIds = [(int) $data['branch_id']];
            $documentHash = $source instanceof BankTransfer
                ? $this->bankTransferHash($source)
                : ($source ? $this->orderSourceHash($source) : strtolower($data['document_hash']));
            if ($source instanceof BankTransfer) {
                $fromBranchId = (int) $source->fromAccount->branch_id;
                $toBranchId = (int) $source->toAccount->branch_id;
                abort_unless($fromBranchId > 0 && $toBranchId > 0, 422, 'Kedua rekening transfer harus terhubung ke cabang.');
                abort_unless((int) $data['branch_id'] === $fromBranchId, 422, 'Branch utama approval harus berasal dari rekening sumber.');
                $branchIds = array_values(array_unique([$fromBranchId, $toBranchId]));
                foreach ($branchIds as $branchId) {
                    abort_unless($request->user()->canAccessBranch($branchId), 403, 'Pengguna harus memiliki akses ke kedua cabang transfer.');
                }
                abort_unless((int) $source->currency_id === (int) $data['currency_id'], 422, 'Mata uang transfer tidak cocok dengan permintaan approval.');
                abort_unless(DecimalAmount::compareAmounts($source->amount, $data['amount']) === 0, 422, 'Nominal transfer tidak cocok dengan permintaan approval.');
            } elseif ($source) {
                abort_unless((int) $source->branch_id === (int) $data['branch_id'], 422, 'Branch dokumen tidak cocok dengan permintaan approval.');
                abort_unless((int) $source->currency_id === (int) $data['currency_id'], 422, 'Mata uang dokumen tidak cocok dengan permintaan approval.');
                abort_unless(DecimalAmount::compareAmounts($source->grand_total, $data['amount']) === 0, 422, 'Nominal dokumen tidak cocok dengan permintaan approval.');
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

            $configuredSteps = $version->steps->filter(function (WorkflowStep $step) use ($data, $branchIds): bool {
                return ($step->branch_id === null || in_array((int) $step->branch_id, $branchIds, true))
                    && ($step->currency_id === null || (int) $step->currency_id === (int) $data['currency_id'])
                    && ($step->min_amount === null || DecimalAmount::compareAmounts($data['amount'], $step->min_amount) >= 0)
                    && ($step->max_amount === null || DecimalAmount::compareAmounts($data['amount'], $step->max_amount) <= 0);
            })->sortBy('step_no')->values();

            $resolved = [];
            foreach ($configuredSteps as $step) {
                $users = $this->resolveApprovers($step, $branchIds);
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
            if ($source instanceof BankTransfer) {
                $assigneeKeys = array_map(
                    fn (array $row): string => $row['step_no'].':'.$row['approver_user_id'],
                    $resolved
                );
                $assigneeUsers = array_column($resolved, 'approver_user_id');
                if (count($assigneeUsers) !== count(array_unique($assigneeUsers))) {
                    throw ValidationException::withMessages(['workflow' => 'Bank Transfer memerlukan approver berbeda untuk setiap step approval.']);
                }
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
            foreach ($branchIds as $branchId) {
                $approval->branchScopes()->create(['branch_id' => $branchId]);
            }
            if ($source instanceof BankTransfer) {
                $source->update(['approval_request_id' => $approval->id, 'status' => 'pending_approval']);
            }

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
                    'branch_ids' => $branchIds,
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

        $request->merge([
            'document_type' => $approvalRequest->document_type,
            'document_id' => $approvalRequest->document_id,
            'branch_id' => $approvalRequest->branch_id,
            'amount' => $approvalRequest->amount,
            'currency_id' => $approvalRequest->currency_id,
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
            $currentHash = $source instanceof BankTransfer
                ? $this->bankTransferHash($source)
                : ($source ? $this->orderSourceHash($source) : null);
            if ($source && ! hash_equals($approval->document_hash, $currentHash)) {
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

            $scopedBranchIds = $approval->branchScopes()->pluck('branch_id')->map(fn ($id): int => (int) $id)->all();
            foreach ($scopedBranchIds as $branchId) {
                abort_unless($request->user()->canAccessBranch($branchId), 403, 'Approver harus memiliki akses ke seluruh cabang dalam scope approval.');
            }
            $workflowVersion = WorkflowVersion::query()->findOrFail($approval->workflow_version_id);
            abort_unless(! $workflowVersion->prevent_self_approval || (int) $approval->submitted_by !== (int) $request->user()->id, 403, 'Maker tidak dapat menyetujui dokumennya sendiri.');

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

    private function lockAndValidateOrderSource(array $data): SalesOrder|PurchaseOrder|BankTransfer|null
    {
        if ($data['document_type'] === 'bank_transfer') {
            abort_unless(ctype_digit((string) $data['document_id']), 404, 'Transfer bank tidak ditemukan.');
            $transfer = BankTransfer::query()->lockForUpdate()->findOrFail((int) $data['document_id']);
            abort_unless(in_array($transfer->status, ['draft', 'revision_required', 'approval_invalidated'], true), 409, 'Status Bank Transfer tidak mengizinkan pengajuan approval.');
            $accounts = CashBankAccount::query()->whereIn('id', [$transfer->from_account_id, $transfer->to_account_id])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            abort_unless($accounts->count() === 2, 422, 'Rekening sumber atau tujuan tidak ditemukan.');
            $transfer->setRelation('fromAccount', $accounts[$transfer->from_account_id]);
            $transfer->setRelation('toAccount', $accounts[$transfer->to_account_id]);
            abort_unless($transfer->fromAccount->is_active && $transfer->toAccount->is_active, 422, 'Kedua rekening harus aktif.');
            abort_unless((int) $transfer->fromAccount->currency_id === (int) $transfer->toAccount->currency_id, 422, 'Mata uang rekening sumber dan tujuan harus sama.');
            return $transfer;
        }
        if (! in_array($data['document_type'], ['sales_order', 'purchase_order'], true)) {
            return null;
        }

        abort_unless(ctype_digit((string) $data['document_id']), 404, 'Dokumen sumber tidak ditemukan.');
        $source = $data['document_type'] === 'sales_order'
            ? SalesOrder::query()->lockForUpdate()->findOrFail((int) $data['document_id'])
            : PurchaseOrder::query()->lockForUpdate()->findOrFail((int) $data['document_id']);

        abort_unless(in_array($source->status, ['draft', 'revision_required', 'approval_invalidated'], true), 409, 'Status dokumen tidak mengizinkan pengajuan approval.');
        $source->setRelation('items', $source->items()->lockForUpdate()->get());
        return $source;
    }

    private function lockOrderSourceForApproval(ApprovalRequest $approval): SalesOrder|PurchaseOrder|BankTransfer|null
    {
        if ($approval->document_type === 'bank_transfer') {
            $transfer = BankTransfer::query()->lockForUpdate()->findOrFail((int) $approval->document_id);
            $accounts = CashBankAccount::query()->whereIn('id', [$transfer->from_account_id, $transfer->to_account_id])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            abort_unless($accounts->count() === 2, 422, 'Rekening sumber atau tujuan tidak ditemukan.');
            $transfer->setRelation('fromAccount', $accounts[$transfer->from_account_id]);
            $transfer->setRelation('toAccount', $accounts[$transfer->to_account_id]);
            return $transfer;
        }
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
        return null;
    }

    private function orderSourceHash(SalesOrder|PurchaseOrder $order): string
    {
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

    private function bankTransferHash(BankTransfer $transfer): string
    {
        return hash('sha256', json_encode([
            'document_type' => 'bank_transfer',
            'id' => (int) $transfer->id,
            'transfer_no' => $transfer->transfer_no,
            'from_account_id' => (int) $transfer->from_account_id,
            'to_account_id' => (int) $transfer->to_account_id,
            'from_branch_id' => (int) $transfer->fromAccount->branch_id,
            'to_branch_id' => (int) $transfer->toAccount->branch_id,
            'from_account_currency_id' => (int) $transfer->fromAccount->currency_id,
            'to_account_currency_id' => (int) $transfer->toAccount->currency_id,
            'from_account_active' => (bool) $transfer->fromAccount->is_active,
            'to_account_active' => (bool) $transfer->toAccount->is_active,
            'transfer_date' => $transfer->transfer_date?->format('Y-m-d'),
            'currency_id' => (int) $transfer->currency_id,
            'amount' => (string) $transfer->getRawOriginal('amount'),
            'fee_amount' => (string) $transfer->getRawOriginal('fee_amount'),
            'external_bank_reference' => $transfer->external_bank_reference,
        ], JSON_THROW_ON_ERROR));
    }

    private function syncOrderSourceStatus(SalesOrder|PurchaseOrder|BankTransfer|null $source, string $status): void
    {
        if (! $source) {
            return;
        }

        $source->status = $status;
        if ($status === 'approved' && ! ($source instanceof BankTransfer)) {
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

    private function resolveApprovers(WorkflowStep $step, array $branchIds)
    {
        $query = User::query()->where('is_active', true);
        if ($step->approver_type === 'role') {
            $query->whereHas('roles', fn ($roles) => $roles->where('roles.id', $step->approver_role_id));
        } else {
            $query->whereKey($step->approver_user_id);
        }

        foreach ($branchIds as $branchId) {
            $query->where(function ($users) use ($branchId): void {
                $users->whereHas('branchAccess', fn ($branches) => $branches->where('branches.id', $branchId))
                    ->orWhereHas('roles', fn ($roles) => $roles->where('is_super_admin', true));
            });
        }

        return $query->orderBy('id')->get();
    }

    private function success(mixed $data, int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $data], $status);
    }
}
