<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BankReconciliation;
use App\Models\BankReconciliationLine;
use App\Models\BankTransfer;
use App\Models\BankTransferDuplicateOverrideAudit;
use App\Models\CashBankAccount;
use App\Models\CashBankTransaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class FinanceCashBankController extends Controller
{
    public function accounts(): JsonResponse
    {
        Gate::authorize('finance.cash-bank.view');
        $query = CashBankAccount::query()->with(['branch:id,code,name', 'currency:id,code,name', 'glAccount:id,account_code,account_name']);
        if (!request()->user()->isSuperAdmin()) {
            $query->where(function ($scope): void {
                $scope->whereNull('branch_id')->orWhereIn('branch_id', request()->user()->branchAccess()->select('branches.id'));
            });
        }
        $rows = $query->orderBy('code')->paginate(min(max((int) request('per_page', 25), 1), 100));
        return $this->success($rows->items(), $this->pagination($rows));
    }

    public function storeAccount(Request $request): JsonResponse
    {
        Gate::authorize('finance.cash-bank.manage');
        $data = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'code' => ['required', 'string', 'max:64', 'unique:cash_bank_accounts,code'],
            'name' => ['required', 'string', 'max:180'],
            'account_type' => ['required', 'string', 'max:40'],
            'currency_id' => ['required', 'integer', 'exists:currencies,id'],
            'gl_account_id' => ['required', 'integer', 'exists:chart_of_accounts,id'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        if (!empty($data['branch_id'])) {
            abort_unless($request->user()->canAccessBranch((int) $data['branch_id']), 403);
        }
        $glAccount = \App\Models\ChartOfAccount::query()->findOrFail($data['gl_account_id']);
        abort_if(!$glAccount->is_active, 422, 'Akun GL harus aktif.');
        $account = CashBankAccount::query()->create($data);
        return $this->success($account->load(['branch', 'currency', 'glAccount']), status: 201);
    }

    public function transactions(): JsonResponse
    {
        Gate::authorize('finance.cash-bank.view');
        $query = CashBankTransaction::query()->with(['account:id,code,name,branch_id', 'currency:id,code', 'journalEntry:id,journal_no']);
        if (!request()->user()->isSuperAdmin()) {
            $query->whereHas('account', function ($account): void {
                $account->whereNull('branch_id')->orWhereIn('branch_id', request()->user()->branchAccess()->select('branches.id'));
            });
        }
        $rows = $query->orderByDesc('transaction_date')->orderByDesc('id')
            ->paginate(min(max((int) request('per_page', 25), 1), 100));
        return $this->success($rows->items(), $this->pagination($rows));
    }

    public function storeTransaction(Request $request): JsonResponse
    {
        Gate::authorize('finance.cash-bank.manage');
        $data = $request->validate([
            'transaction_no' => ['required', 'string', 'max:64', 'unique:cash_bank_transactions,transaction_no'],
            'account_id' => ['required', 'integer', 'exists:cash_bank_accounts,id'],
            'transaction_type' => ['required', 'string', 'max:40'],
            'transaction_date' => ['required', 'date_format:Y-m-d'],
            'currency_id' => ['required', 'integer', 'exists:currencies,id'],
            'exchange_rate' => ['prohibited'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'base_amount' => ['prohibited'],
            'source_type' => ['nullable', 'string', 'max:100'],
            'source_id' => ['nullable', 'integer'],
            'status' => ['prohibited'],
            'journal_entry_id' => ['prohibited'],
        ]);
        $account = CashBankAccount::query()->findOrFail($data['account_id']);
        abort_unless($account->is_active, 422, 'Akun kas/bank tidak aktif.');
        abort_unless($account->currency_id === (int) $data['currency_id'], 422, 'Mata uang transaksi harus sama dengan mata uang akun kas/bank.');
        abort_unless($account->currency?->code === 'IDR', 422, 'Pencatatan transaksi mata uang non-IDR ditahan sampai kebijakan kurs disahkan.');
        abort_unless($account->branch_id === null || $request->user()->canAccessBranch((int) $account->branch_id), 403);
        $data['base_amount'] = $data['amount'];
        $data['status'] = 'draft';
        $data['journal_entry_id'] = null;
        $transaction = DB::transaction(fn () => CashBankTransaction::query()->create($data));
        return $this->success($transaction->load(['account', 'currency', 'journalEntry']), status: 201);
    }

    public function transfers(): JsonResponse
    {
        Gate::authorize('finance.cash-bank.view');
        $query = BankTransfer::query()->with(['fromAccount:id,code,name,branch_id', 'toAccount:id,code,name,branch_id', 'currency:id,code']);
        if (!request()->user()->isSuperAdmin()) {
            $ids = CashBankAccount::query()->whereNull('branch_id')
                ->orWhereIn('branch_id', request()->user()->branchAccess()->select('branches.id'))->select('id');
            $query->whereIn('from_account_id', $ids)->whereIn('to_account_id', $ids);
        }
        $rows = $query->orderByDesc('transfer_date')->orderByDesc('id')
            ->paginate(min(max((int) request('per_page', 25), 1), 100));
        return $this->success($rows->items(), $this->pagination($rows));
    }

    public function storeTransfer(Request $request): JsonResponse
    {
        Gate::authorize('finance.cash-bank.manage');
        $data = $request->validate([
            'transfer_no' => ['required', 'string', 'max:64', 'unique:bank_transfers,transfer_no'],
            'from_account_id' => ['required', 'integer', 'different:to_account_id', 'exists:cash_bank_accounts,id'],
            'to_account_id' => ['required', 'integer', 'exists:cash_bank_accounts,id'],
            'transfer_date' => ['required', 'date_format:Y-m-d'],
            'currency_id' => ['required', 'integer', 'exists:currencies,id'],
            'amount' => ['required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,4})?$/', 'not_regex:/^0+(?:\.0{1,4})?$/'],
            'fee_amount' => ['sometimes', 'string', 'regex:/^\d{1,16}(?:\.\d{1,4})?$/'],
            'external_bank_reference' => ['nullable', 'string', 'max:120'],
            'duplicate_override' => ['sometimes', 'boolean'],
            'duplicate_override_reason' => ['required_if:duplicate_override,true', 'nullable', 'string', 'max:500'],
        ]);

        $overrideRequested = (bool) ($data['duplicate_override'] ?? false);
        $overrideReason = trim((string) ($data['duplicate_override_reason'] ?? ''));
        unset($data['duplicate_override'], $data['duplicate_override_reason']);
        if ($overrideRequested) {
            Gate::authorize('finance.bank-transfers.duplicate.override');
            abort_if($overrideReason === '', 422, 'Alasan override duplikasi wajib diisi.');
        }

        $result = DB::transaction(function () use ($data, $request, $overrideRequested, $overrideReason): BankTransfer|JsonResponse {
            $accounts = CashBankAccount::query()->whereIn('id', [$data['from_account_id'], $data['to_account_id']])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            abort_if($accounts->count() !== 2, 422);
            $from = $accounts[$data['from_account_id']];
            $to = $accounts[$data['to_account_id']];
            abort_unless($from->is_active && $to->is_active, 422, 'Kedua akun harus aktif.');
            abort_unless((int) $from->currency_id === (int) $to->currency_id && (int) $from->currency_id === (int) $data['currency_id'], 422, 'Transfer harus menggunakan mata uang yang sama pada kedua akun.');
            abort_unless(\App\Models\Currency::query()->whereKey($data['currency_id'])->value('code') === 'IDR', 422, 'Transfer mata uang non-IDR ditahan sampai kebijakan kurs disahkan.');
            foreach ([$from, $to] as $account) {
                abort_unless($account->branch_id === null || $request->user()->canAccessBranch((int) $account->branch_id), 403);
            }

            $feeAmount = $data['fee_amount'] ?? '0.0000';
            $duplicatesQuery = BankTransfer::query()
                ->where('from_account_id', $from->id)
                ->where(function ($query) use ($data): void {
                    $query->where(function ($exact) use ($data): void {
                        $exact->where('to_account_id', $data['to_account_id'])
                            ->whereDate('transfer_date', $data['transfer_date'])
                            ->where('currency_id', $data['currency_id'])
                            ->where('amount', $data['amount'])
                            ->where('fee_amount', $data['fee_amount'] ?? '0.0000');
                    });

                    if (! empty($data['external_bank_reference'])) {
                        $query->orWhere('external_bank_reference', $data['external_bank_reference']);
                    }
                })
                ->orderBy('id')
                ->lockForUpdate();

            $duplicates = $duplicatesQuery->get([
                'id', 'transfer_no', 'to_account_id', 'transfer_date', 'currency_id',
                'amount', 'fee_amount', 'external_bank_reference',
            ]);

            $matchedCriteria = $duplicates->mapWithKeys(function (BankTransfer $item) use ($data): array {
                $criteria = [];
                if ((int) $item->to_account_id === (int) $data['to_account_id']) {
                    $criteria[] = 'destination_account';
                }
                if ($item->transfer_date->format('Y-m-d') === $data['transfer_date']) {
                    $criteria[] = 'transfer_date';
                }
                if ((int) $item->currency_id === (int) $data['currency_id']) {
                    $criteria[] = 'currency';
                }
                if (bccomp((string) $item->amount, (string) $data['amount'], 4) === 0) {
                    $criteria[] = 'principal_amount';
                }
                if (bccomp((string) $item->fee_amount, (string) ($data['fee_amount'] ?? '0.0000'), 4) === 0) {
                    $criteria[] = 'fee_amount';
                }
                if (! empty($data['external_bank_reference'])
                    && $item->external_bank_reference === $data['external_bank_reference']) {
                    $criteria[] = 'external_bank_reference';
                }

                return [(string) $item->id => $criteria];
            })->all();

            if ($duplicates->isNotEmpty() && ! $overrideRequested) {
                return response()->json([
                    'message' => 'Ditemukan transfer dengan karakteristik yang sama. Periksa kandidat sebelum melanjutkan; override memerlukan izin khusus dan alasan.',
                    'code' => 'BANK_TRANSFER_POTENTIAL_DUPLICATE',
                    'requires_override' => true,
                    'duplicates' => $duplicates->map(fn (BankTransfer $item): array => [
                        'id' => $item->id,
                        'transfer_no' => $item->transfer_no,
                        'matched_criteria' => $matchedCriteria[(string) $item->id] ?? [],
                    ])->values(),
                ], 409);
            }

            $data['status'] = 'draft';
            $transfer = BankTransfer::query()->create($data);
            if ($duplicates->isNotEmpty()) {
                BankTransferDuplicateOverrideAudit::query()->create([
                    'bank_transfer_id' => $transfer->id,
                    'actor_id' => $request->user()->id,
                    'duplicate_transfer_ids' => $duplicates->pluck('id')->map(fn ($id): int => (int) $id)->all(),
                    'matched_criteria' => [
                        'from_account_id' => (int) $from->id,
                        'matches_by_transfer_id' => $matchedCriteria,
                    ],
                    'reason' => $overrideReason,
                ]);
            }

            return $transfer;
        });

        if ($result instanceof JsonResponse) {
            return $result;
        }

        return $this->success($result->load(['fromAccount', 'toAccount', 'currency']), status: 201);
    }

    public function reconciliations(): JsonResponse
    {
        Gate::authorize('finance.bank-reconciliation.view');
        $query = BankReconciliation::query()->with(['account:id,code,name,branch_id', 'lines']);
        if (!request()->user()->isSuperAdmin()) {
            $query->whereHas('account', function ($account): void {
                $account->whereNull('branch_id')->orWhereIn('branch_id', request()->user()->branchAccess()->select('branches.id'));
            });
        }
        $rows = $query->orderByDesc('statement_end')->paginate(min(max((int) request('per_page', 25), 1), 100));
        return $this->success($rows->items(), $this->pagination($rows));
    }

    public function storeReconciliation(Request $request): JsonResponse
    {
        Gate::authorize('finance.bank-reconciliation.manage');
        $data = $request->validate([
            'account_id' => ['required', 'integer', 'exists:cash_bank_accounts,id'],
            'statement_start' => ['required', 'date_format:Y-m-d'],
            'statement_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:statement_start'],
            'opening_balance' => ['required', 'string', 'regex:/^-?\\d{1,16}(?:\\.\\d{1,4})?$/'],
            'closing_balance' => ['required', 'string', 'regex:/^-?\\d{1,16}(?:\\.\\d{1,4})?$/'],
            'lines' => ['sometimes', 'array'],
            'lines.*.bank_transaction_id' => ['nullable', 'integer', 'exists:cash_bank_transactions,id'],
            'lines.*.statement_date' => ['required', 'date_format:Y-m-d'],
            'lines.*.statement_ref' => ['nullable', 'string', 'max:120'],
            'lines.*.statement_amount' => ['required', 'string', 'regex:/^-?\\d{1,16}(?:\\.\\d{1,4})?$/'],
            'lines.*.match_status' => ['required', 'string', 'max:20'],
        ]);
        $account = CashBankAccount::query()->findOrFail($data['account_id']);
        abort_unless($account->branch_id === null || $request->user()->canAccessBranch((int) $account->branch_id), 403);
        $reconciliation = DB::transaction(function () use ($data, $request): BankReconciliation {
            $reconciliation = BankReconciliation::query()->create([
                'account_id' => $data['account_id'], 'statement_start' => $data['statement_start'],
                'statement_end' => $data['statement_end'], 'opening_balance' => $data['opening_balance'],
                'closing_balance' => $data['closing_balance'], 'status' => 'draft',
                'reconciled_by' => $request->user()->id,
            ]);
            foreach ($data['lines'] ?? [] as $line) {
                abort_unless($line['statement_date'] >= $data['statement_start'] && $line['statement_date'] <= $data['statement_end'], 422, 'Tanggal baris rekening koran di luar rentang rekonsiliasi.');
                if (!empty($line['bank_transaction_id'])) {
                    $transaction = CashBankTransaction::query()->whereKey($line['bank_transaction_id'])->lockForUpdate()->firstOrFail();
                    abort_unless($transaction->account_id === $account->id, 422, 'Transaksi harus berasal dari akun yang direkonsiliasi.');
                    abort_unless($transaction->transaction_date >= $data['statement_start'] && $transaction->transaction_date <= $data['statement_end'], 422, 'Transaksi di luar rentang rekening koran.');
                }
                $reconciliation->lines()->create($line);
            }
            return $reconciliation->load(['account', 'lines.bankTransaction']);
        });
        return $this->success($reconciliation, status: 201);
    }

    public function matchLine(Request $request, BankReconciliationLine $line): JsonResponse
    {
        Gate::authorize('finance.bank-reconciliation.manage');
        $data = $request->validate([
            'bank_transaction_id' => ['nullable', 'integer', 'exists:cash_bank_transactions,id'],
            'match_status' => ['required', 'string', 'max:20'],
        ]);
        $updated = DB::transaction(function () use ($data, $line, $request): BankReconciliationLine {
            $reconciliation = BankReconciliation::query()->whereKey($line->reconciliation_id)
                ->with('account')->lockForUpdate()->firstOrFail();
            abort_unless($reconciliation->account->branch_id === null || $request->user()->canAccessBranch((int) $reconciliation->account->branch_id), 403);
            abort_unless($reconciliation->status === 'draft', 422, 'Rekonsiliasi yang bukan draft tidak dapat diubah.');

            $lockedLine = BankReconciliationLine::query()->whereKey($line->id)->lockForUpdate()->firstOrFail();
            if (!empty($data['bank_transaction_id'])) {
                $transaction = CashBankTransaction::query()->whereKey($data['bank_transaction_id'])->lockForUpdate()->firstOrFail();
                abort_unless($transaction->account_id === $reconciliation->account_id, 422);
                abort_unless($transaction->transaction_date >= $reconciliation->statement_start && $transaction->transaction_date <= $reconciliation->statement_end, 422);
            }
            $lockedLine->update($data);
            return $lockedLine->fresh('bankTransaction');
        });
        return $this->success($updated);
    }

    private function pagination($rows): array
    {
        return ['current_page' => $rows->currentPage(), 'per_page' => $rows->perPage(), 'last_page' => $rows->lastPage(), 'total' => $rows->total()];
    }

    private function success(mixed $data, array $pagination = [], int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $data, 'meta' => array_filter([
            'pagination' => $pagination ?: null, 'timestamp' => now()->toISOString(),
        ])], $status);
    }
}
