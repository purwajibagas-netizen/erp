<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ApOpenItem;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\FinancialPeriod;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\OutboxMessage;
use App\Models\SupplierPayment;
use App\Models\SupplierPaymentAllocation;
use App\Models\SupplierPaymentReversal;
use App\Services\DocumentNumberService;
use App\Support\DecimalAmount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SupplierPaymentController extends Controller
{
    public function options(Request $request): JsonResponse
    {
        Gate::authorize('accounting.payments.post');
        $bankAccounts = ChartOfAccount::query()
            ->where('is_active', true)->where('account_type', 'ASSET')->where('normal_balance', 'DEBIT')
            ->whereIn('cash_bank_type', ['CASH', 'BANK'])
            ->whereDoesntHave('children')->orderBy('account_code')
            ->get(['id', 'account_code', 'account_name', 'cash_bank_type']);

        return $this->success([
            'bank_accounts' => $bankAccounts,
            'base_currency_id' => DB::table('company_profile')->value('base_currency_id'),
        ]);
    }

    public function openItems(Request $request): JsonResponse
    {
        Gate::authorize('accounting.ap.view');
        $query = ApOpenItem::query()->with(['supplier:id,code,name', 'branch:id,code,name', 'currency:id,code', 'invoice:id,document_no,supplier_invoice_no', 'account:id,account_code,account_name'])->where('status', 'open')->where('outstanding_amount', '>', 0);
        if (! $request->user()->isSuperAdmin()) {
            $query->whereIn('branch_id', $request->user()->branchAccess()->select('branches.id'));
        }
        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', $request->integer('supplier_id'));
        }
        if ($request->filled('due_before')) {
            $query->whereDate('due_date', '<=', $request->string('due_before')->toString());
        }

        return $this->success($query->orderByRaw('due_date IS NULL')->orderBy('due_date')->orderBy('id')->paginate(min($request->integer('per_page', 25), 100)));
    }

    public function aging(Request $request): JsonResponse
    {
        Gate::authorize('accounting.ap.view');
        $filters = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'as_of' => ['nullable', 'date'],
        ]);
        if (! $request->user()->isSuperAdmin()) {
            abort_if(isset($filters['branch_id']) && ! $request->user()->canAccessBranch((int) $filters['branch_id']), 403);
        }
        $asOf = Carbon::parse($filters['as_of'] ?? now()->toDateString())->startOfDay();
        $query = ApOpenItem::query()->with(['supplier:id,code,name', 'branch:id,code,name', 'currency:id,code']);
        $query->where('status', 'open')->where('outstanding_amount', '>', 0);
        if (! $request->user()->isSuperAdmin()) {
            $query->whereIn('branch_id', $request->user()->branchAccess()->select('branches.id'));
        }
        if (isset($filters['branch_id'])) {
            $query->where('branch_id', $filters['branch_id']);
        }

        $buckets = ['current' => '0.0000', 'overdue_1_30' => '0.0000', 'overdue_31_60' => '0.0000', 'overdue_61_90' => '0.0000', 'overdue_over_90' => '0.0000', 'no_due_date' => '0.0000'];
        $supplierTotals = [];
        foreach ($query->orderBy('due_date')->get() as $item) {
            if (! $item->due_date) {
                $bucket = 'no_due_date';
            } elseif ($item->due_date->startOfDay()->greaterThanOrEqualTo($asOf)) {
                $bucket = 'current';
            } else {
                $daysOverdue = (int) $item->due_date->startOfDay()->diffInDays($asOf);
                $bucket = match (true) {
                    $daysOverdue <= 30 => 'overdue_1_30',
                    $daysOverdue <= 60 => 'overdue_31_60',
                    $daysOverdue <= 90 => 'overdue_61_90',
                    default => 'overdue_over_90',
                };
            }
            $amount = (string) $item->outstanding_amount;
            $buckets[$bucket] = DecimalAmount::add($buckets[$bucket], $amount);
            $key = $item->branch_id.':'.$item->supplier_id;
            $supplierTotals[$key] ??= [
                'branch' => $item->branch,
                'supplier' => $item->supplier,
                'currency' => $item->currency,
                'buckets' => array_fill_keys(array_keys($buckets), '0.0000'),
                'total' => '0.0000',
            ];
            $supplierTotals[$key]['buckets'][$bucket] = DecimalAmount::add($supplierTotals[$key]['buckets'][$bucket], $amount);
            $supplierTotals[$key]['total'] = DecimalAmount::add($supplierTotals[$key]['total'], $amount);
        }

        return $this->success([
            'as_of' => $asOf->toDateString(),
            'totals' => $buckets,
            'total_outstanding' => array_reduce($buckets, fn (string $carry, string $amount): string => DecimalAmount::add($carry, $amount), '0.0000'),
            'suppliers' => array_values($supplierTotals),
        ]);
    }

    public function reconciliation(Request $request): JsonResponse
    {
        Gate::authorize('accounting.ap.view');
        $filters = $request->validate(['branch_id' => ['nullable', 'integer', 'exists:branches,id']]);
        if (! $request->user()->isSuperAdmin()) {
            abort_if(isset($filters['branch_id']) && ! $request->user()->canAccessBranch((int) $filters['branch_id']), 403);
        }
        $branchIds = ! $request->user()->isSuperAdmin()
            ? $request->user()->branchAccess()->select('branches.id')
            : null;
        $subledgerQuery = DB::table('ap_open_items')
            ->select('branch_id', 'ap_account_id', DB::raw('SUM(outstanding_amount) as subledger_balance'))
            ->groupBy('branch_id', 'ap_account_id');
        $apAccountIds = DB::table('ap_open_items')->distinct()->pluck('ap_account_id');
        $ledgerQuery = DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_entries.status', 'posted')
            ->whereIn('journal_lines.account_id', $apAccountIds)
            ->select('journal_lines.branch_id', 'journal_lines.account_id as ap_account_id')
            ->selectRaw('SUM(COALESCE(journal_lines.base_credit, 0) - COALESCE(journal_lines.base_debit, 0)) as ledger_balance')
            ->groupBy('journal_lines.branch_id', 'journal_lines.account_id');
        if ($branchIds !== null) {
            $subledgerQuery->whereIn('branch_id', $branchIds);
            $ledgerQuery->whereIn('journal_lines.branch_id', $branchIds);
        }
        if (isset($filters['branch_id'])) {
            $subledgerQuery->where('branch_id', $filters['branch_id']);
            $ledgerQuery->where('journal_lines.branch_id', $filters['branch_id']);
        }
        $subledger = $subledgerQuery->get()->keyBy(fn ($row): string => $row->branch_id.':'.$row->ap_account_id);
        $ledger = $ledgerQuery->get()->keyBy(fn ($row): string => $row->branch_id.':'.$row->ap_account_id);
        $keys = $subledger->keys()->merge($ledger->keys())->unique()->values();
        $rows = $keys->map(function (string $key) use ($subledger, $ledger): array {
            [$branchId, $accountId] = array_map('intval', explode(':', $key));
            $subledgerBalance = (string) ($subledger->get($key)->subledger_balance ?? '0.0000');
            $ledgerBalance = (string) ($ledger->get($key)->ledger_balance ?? '0.0000');
            $difference = bcsub($ledgerBalance, $subledgerBalance, 4);
            $account = ChartOfAccount::query()->find($accountId);
            $branch = Branch::query()->find($branchId);

            return [
                'branch_id' => $branchId,
                'branch_code' => $branch?->code,
                'branch_name' => $branch?->name,
                'account_id' => $accountId,
                'account_code' => $account?->account_code,
                'account_name' => $account?->account_name,
                'subledger_balance' => $subledgerBalance,
                'ledger_balance' => $ledgerBalance,
                'difference' => $difference,
                'status' => bccomp($difference, '0.0000', 4) === 0 ? 'reconciled' : 'difference',
            ];
        })->values();

        return $this->success(['rows' => $rows, 'is_reconciled' => $rows->every(fn (array $row): bool => $row['status'] === 'reconciled')]);
    }

    public function payments(Request $request): JsonResponse
    {
        Gate::authorize('accounting.payments.view');
        $query = SupplierPayment::query()->with(['supplier:id,code,name', 'branch:id,code,name', 'currency:id,code', 'bankAccount:id,account_code,account_name', 'journalEntry:id,journal_no,status', 'reversal:id,supplier_payment_id,journal_entry_id,reversal_date,reason', 'allocations.openItem.invoice:id,document_no,supplier_invoice_no']);
        if (! $request->user()->isSuperAdmin()) {
            $query->whereIn('branch_id', $request->user()->branchAccess()->select('branches.id'));
        }

        return $this->success($query->latest('payment_date')->latest('id')->paginate(min($request->integer('per_page', 25), 100)));
    }

    public function store(Request $request, DocumentNumberService $numberService): JsonResponse
    {
        Gate::authorize('accounting.payments.post');
        $data = $request->validate([
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'payment_date' => ['required', 'date'],
            'bank_account_id' => ['required', 'integer', 'exists:chart_of_accounts,id'],
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'payment_method' => ['nullable', 'string', 'max:30'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'allocations' => ['required', 'array', 'min:1'],
            'allocations.*.ap_open_item_id' => ['required', 'integer', 'distinct', 'exists:ap_open_items,id'],
            'allocations.*.allocated_amount' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
        ]);
        abort_unless($request->user()->isSuperAdmin() || $request->user()->canAccessBranch((int) $data['branch_id']), 403);

        $payment = DB::transaction(function () use ($request, $data, $numberService): SupplierPayment {
            $company = DB::table('company_profile')->first();
            abort_unless($company && $company->base_currency_id, 409, 'Mata uang dasar perusahaan belum dikonfigurasi.');
            $bankAccount = ChartOfAccount::query()->lockForUpdate()->findOrFail($data['bank_account_id']);
            if (! $bankAccount->isPostable() || $bankAccount->account_type !== 'ASSET' || $bankAccount->normal_balance !== 'DEBIT' || ! in_array($bankAccount->cash_bank_type, ['CASH', 'BANK'], true)) {
                throw ValidationException::withMessages(['bank_account_id' => 'Akun pembayaran harus diklasifikasikan sebagai KAS atau BANK, berjenis ASSET aktif, leaf account, dan bersaldo normal DEBIT.']);
            }

            $ids = collect($data['allocations'])->pluck('ap_open_item_id')->map(fn ($id) => (int) $id)->sort()->values();
            $items = ApOpenItem::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($items->count() !== $ids->count()) {
                throw ValidationException::withMessages(['allocations' => 'Satu atau lebih AP open item tidak ditemukan.']);
            }
            $date = Carbon::parse($data['payment_date']);
            $total = '0.0000';
            foreach ($data['allocations'] as $allocation) {
                $item = $items->get((int) $allocation['ap_open_item_id']);
                if ($item->status !== 'open' || $date->toDateString() < $item->invoice_date->toDateString() || (int) $item->supplier_id !== (int) $data['supplier_id'] || (int) $item->branch_id !== (int) $data['branch_id'] || (int) $item->currency_id !== (int) $company->base_currency_id) {
                    throw ValidationException::withMessages(['allocations' => 'Semua invoice harus open, milik supplier dan cabang yang sama, serta menggunakan mata uang dasar perusahaan.']);
                }
                if (DecimalAmount::compareAmounts((string) $allocation['allocated_amount'], (string) $item->outstanding_amount) > 0) {
                    throw ValidationException::withMessages(['allocations' => "Alokasi melebihi saldo invoice {$item->purchase_invoice_id}."]);
                }
                $total = DecimalAmount::add($total, (string) $allocation['allocated_amount']);
            }
            if (DecimalAmount::compareAmounts($total, (string) $data['amount']) !== 0) {
                throw ValidationException::withMessages(['amount' => 'Total alokasi harus sama persis dengan nilai pembayaran.']);
            }

            $period = FinancialPeriod::query()->where('status', 'open')->whereDate('start_date', '<=', $date->toDateString())->whereDate('end_date', '>=', $date->toDateString())->lockForUpdate()->first();
            if (! $period) {
                throw ValidationException::withMessages(['payment_date' => 'Tidak ditemukan periode keuangan terbuka untuk tanggal pembayaran.']);
            }
            try {
                $paymentNo = $numberService->next('supplier_payment', (int) $data['branch_id'], $date);
                $journalNo = $numberService->next('journal_entry', (int) $data['branch_id'], $date);
            } catch (\RuntimeException|\InvalidArgumentException) {
                throw ValidationException::withMessages(['payment_no' => 'Sequence supplier_payment dan journal_entry harus aktif untuk tahun fiskal dan cabang pembayaran.']);
            }

            $payment = SupplierPayment::query()->create([
                'payment_no' => $paymentNo,
                'supplier_id' => $data['supplier_id'],
                'branch_id' => $data['branch_id'],
                'currency_id' => $company->base_currency_id,
                'bank_account_id' => $bankAccount->id,
                'payment_date' => $date->toDateString(),
                'amount' => $total,
                'payment_method' => $data['payment_method'] ?? null,
                'reference_no' => $data['reference_no'] ?? null,
                'status' => 'draft',
                'created_by' => $request->user()->id,
            ]);

            $journal = JournalEntry::query()->create([
                'journal_no' => $journalNo,
                'branch_id' => $data['branch_id'],
                'period_id' => $period->id,
                'journal_date' => $date->toDateString(),
                'description' => 'Pembayaran supplier '.$paymentNo,
                'currency_id' => $company->base_currency_id,
                'exchange_rate' => '1.00000000',
                'status' => 'posted',
                'source_type' => 'supplier_payment',
                'source_id' => $payment->id,
                'posted_at' => now(),
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);

            $apTotals = [];
            foreach ($data['allocations'] as $index => $allocation) {
                $item = $items->get((int) $allocation['ap_open_item_id']);
                $amount = (string) $allocation['allocated_amount'];
                SupplierPaymentAllocation::query()->create(['supplier_payment_id' => $payment->id, 'ap_open_item_id' => $item->id, 'allocated_amount' => $amount]);
                $item->outstanding_amount = DecimalAmount::subtractAmounts((string) $item->outstanding_amount, $amount);
                $item->status = DecimalAmount::compareAmounts((string) $item->outstanding_amount, '0') === 0 ? 'paid' : 'open';
                $item->save();
                $apTotals[$item->ap_account_id] = DecimalAmount::add($apTotals[$item->ap_account_id] ?? '0.0000', $amount);
            }

            $lineNo = 1;
            foreach ($apTotals as $accountId => $amount) {
                JournalLine::query()->create([
                    'journal_entry_id' => $journal->id, 'line_no' => $lineNo++, 'account_id' => $accountId,
                    'branch_id' => $data['branch_id'], 'currency_id' => $company->base_currency_id,
                    'foreign_debit' => $amount, 'foreign_credit' => '0.0000', 'base_debit' => $amount, 'base_credit' => '0.0000',
                    'description' => 'Pelunasan utang supplier '.$paymentNo, 'supplier_id' => $data['supplier_id'],
                    'created_by' => $request->user()->id, 'updated_by' => $request->user()->id,
                ]);
            }
            JournalLine::query()->create([
                'journal_entry_id' => $journal->id, 'line_no' => $lineNo, 'account_id' => $bankAccount->id,
                'branch_id' => $data['branch_id'], 'currency_id' => $company->base_currency_id,
                'foreign_debit' => '0.0000', 'foreign_credit' => $total, 'base_debit' => '0.0000', 'base_credit' => $total,
                'description' => 'Pembayaran supplier '.$paymentNo, 'supplier_id' => $data['supplier_id'],
                'created_by' => $request->user()->id, 'updated_by' => $request->user()->id,
            ]);

            $payment->update(['journal_entry_id' => $journal->id, 'status' => 'posted']);
            OutboxMessage::query()->create([
                'event_id' => (string) Str::uuid(), 'event_type' => 'SupplierPaymentPosted',
                'aggregate_type' => 'supplier_payment', 'aggregate_id' => (string) $payment->id,
                'payload' => ['supplier_payment_id' => $payment->id, 'payment_no' => $paymentNo, 'journal_entry_id' => $journal->id, 'amount' => $total],
                'occurred_at' => now(), 'available_at' => now(),
            ]);

            return $payment->load(['supplier:id,code,name', 'branch:id,code,name', 'currency:id,code', 'bankAccount:id,account_code,account_name', 'journalEntry:id,journal_no,status', 'reversal:id,supplier_payment_id,journal_entry_id,reversal_date,reason', 'allocations.openItem.invoice:id,document_no,supplier_invoice_no']);
        }, 3);

        return $this->success($payment, 201);
    }

    public function reverse(Request $request, SupplierPayment $supplierPayment, DocumentNumberService $numberService): JsonResponse
    {
        Gate::authorize('accounting.payments.reverse');
        $data = $request->validate([
            'reversal_date' => ['required', 'date'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);
        abort_unless($request->user()->isSuperAdmin() || $request->user()->canAccessBranch((int) $supplierPayment->branch_id), 403);

        $reversal = DB::transaction(function () use ($request, $supplierPayment, $data, $numberService): SupplierPaymentReversal {
            $payment = SupplierPayment::query()->whereKey($supplierPayment->id)->lockForUpdate()->firstOrFail();
            if ($payment->status !== 'posted' || ! $payment->journal_entry_id) {
                throw ValidationException::withMessages(['supplier_payment' => 'Hanya pembayaran yang sudah posted yang dapat dibalik.']);
            }
            if (SupplierPaymentReversal::query()->where('supplier_payment_id', $payment->id)->exists()) {
                throw ValidationException::withMessages(['supplier_payment' => 'Pembayaran ini sudah memiliki jurnal pembalik.']);
            }

            $date = Carbon::parse($data['reversal_date']);
            if ($date->toDateString() < $payment->payment_date->toDateString()) {
                throw ValidationException::withMessages(['reversal_date' => 'Tanggal pembalik tidak boleh lebih awal dari tanggal pembayaran.']);
            }
            $period = FinancialPeriod::query()->where('status', 'open')
                ->whereDate('start_date', '<=', $date->toDateString())
                ->whereDate('end_date', '>=', $date->toDateString())
                ->lockForUpdate()->first();
            if (! $period) {
                throw ValidationException::withMessages(['reversal_date' => 'Tidak ditemukan periode keuangan terbuka untuk tanggal pembalik.']);
            }

            $originalJournal = JournalEntry::query()->with('lines')->whereKey($payment->journal_entry_id)->lockForUpdate()->firstOrFail();
            if ($originalJournal->status !== 'posted' || $originalJournal->reversed_entry_id !== null) {
                throw ValidationException::withMessages(['supplier_payment' => 'Jurnal pembayaran tidak berada dalam status yang dapat dibalik.']);
            }
            $allocations = SupplierPaymentAllocation::query()->where('supplier_payment_id', $payment->id)->orderBy('id')->get();
            if ($allocations->isEmpty()) {
                throw ValidationException::withMessages(['supplier_payment' => 'Alokasi pembayaran tidak ditemukan; pembalikan dihentikan untuk menjaga subledger.']);
            }
            $itemIds = $allocations->pluck('ap_open_item_id')->unique()->sort()->values();
            $items = ApOpenItem::query()->whereIn('id', $itemIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($items->count() !== $itemIds->count()) {
                throw ValidationException::withMessages(['supplier_payment' => 'AP open item terkait tidak lengkap; pembalikan dihentikan.']);
            }
            foreach ($allocations as $allocation) {
                $item = $items->get($allocation->ap_open_item_id);
                if ((int) $item->supplier_id !== (int) $payment->supplier_id || (int) $item->branch_id !== (int) $payment->branch_id || (int) $item->currency_id !== (int) $payment->currency_id) {
                    throw ValidationException::withMessages(['supplier_payment' => 'Dimensi AP open item tidak cocok dengan pembayaran; pembalikan dihentikan.']);
                }
            }

            try {
                $journalNo = $numberService->next('journal_entry', (int) $payment->branch_id, $date);
            } catch (\RuntimeException|\InvalidArgumentException) {
                throw ValidationException::withMessages(['reversal_date' => 'Sequence journal_entry harus aktif untuk tahun fiskal dan cabang pembalik.']);
            }

            $reversal = SupplierPaymentReversal::query()->create([
                'supplier_payment_id' => $payment->id,
                'journal_entry_id' => null,
                'reversal_date' => $date->toDateString(),
                'reason' => trim($data['reason']),
                'created_by' => $request->user()->id,
            ]);

            $journal = JournalEntry::query()->create([
                'journal_no' => $journalNo,
                'branch_id' => $payment->branch_id,
                'period_id' => $period->id,
                'journal_date' => $date->toDateString(),
                'description' => 'Pembalikan pembayaran supplier '.$payment->payment_no,
                'currency_id' => $payment->currency_id,
                'exchange_rate' => $originalJournal->exchange_rate,
                'status' => 'posted',
                'source_type' => 'supplier_payment_reversal',
                'source_id' => $reversal->id,
                'reversed_entry_id' => $originalJournal->id,
                'posted_at' => now(),
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);
            $reversal->update(['journal_entry_id' => $journal->id]);

            foreach ($originalJournal->lines as $line) {
                JournalLine::query()->create([
                    'journal_entry_id' => $journal->id,
                    'line_no' => $line->line_no,
                    'account_id' => $line->account_id,
                    'branch_id' => $line->branch_id,
                    'currency_id' => $line->currency_id,
                    'foreign_debit' => $line->foreign_credit,
                    'foreign_credit' => $line->foreign_debit,
                    'base_debit' => $line->base_credit,
                    'base_credit' => $line->base_debit,
                    'description' => 'Pembalikan: '.$line->description,
                    'supplier_id' => $line->supplier_id,
                    'customer_id' => $line->customer_id,
                    'created_by' => $request->user()->id,
                    'updated_by' => $request->user()->id,
                ]);
            }

            foreach ($allocations as $allocation) {
                $item = $items->get($allocation->ap_open_item_id);
                $item->outstanding_amount = DecimalAmount::add((string) $item->outstanding_amount, (string) $allocation->allocated_amount);
                if (DecimalAmount::compareAmounts((string) $item->outstanding_amount, (string) $item->original_amount) > 0) {
                    throw ValidationException::withMessages(['supplier_payment' => 'Saldo AP setelah pembalikan melebihi nilai invoice awal.']);
                }
                $item->status = 'open';
                $item->save();
            }

            OutboxMessage::query()->create([
                'event_id' => (string) Str::uuid(),
                'event_type' => 'SupplierPaymentReversed',
                'aggregate_type' => 'supplier_payment',
                'aggregate_id' => (string) $payment->id,
                'payload' => ['supplier_payment_id' => $payment->id, 'payment_no' => $payment->payment_no, 'reversal_id' => $reversal->id, 'reversal_journal_id' => $journal->id, 'original_journal_id' => $originalJournal->id, 'amount' => $payment->amount],
                'occurred_at' => now(),
                'available_at' => now(),
            ]);

            return $reversal->load(['payment:id,payment_no,amount,status', 'journalEntry:id,journal_no,status,reversed_entry_id']);
        }, 3);

        return $this->success($reversal, 201);
    }

    private function success(mixed $data, int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $data, 'meta' => ['timestamp' => now()->toISOString()]], $status);
    }
}
