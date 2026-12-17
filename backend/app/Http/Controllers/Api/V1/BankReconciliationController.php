<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BankReconciliationAuditEvent;
use App\Models\BankReconciliationCarryForward;
use App\Models\BankStatementImport;
use App\Models\BankStatementLine;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\Currency;
use App\Models\FinancialPeriod;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\OutboxMessage;
use App\Services\DocumentNumberService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class BankReconciliationController extends Controller
{
    public function options(Request $request): JsonResponse
    {
        Gate::authorize('accounting.bank-reconciliation.view');
        $accounts = ChartOfAccount::query()->where('is_active', true)->where('account_type', 'ASSET')
            ->where('normal_balance', 'DEBIT')->whereIn('cash_bank_type', ['CASH', 'BANK'])
            ->whereDoesntHave('children')->orderBy('account_code')->get(['id', 'account_code', 'account_name', 'cash_bank_type']);
        $adjustmentAccounts = ChartOfAccount::query()->where('is_active', true)->whereDoesntHave('children')->whereIn('account_type', ['EXPENSE', 'REVENUE'])->orderBy('account_code')->get(['id', 'account_code', 'account_name', 'account_type', 'normal_balance']);
        $branches = Branch::query()->whereIn('id', $request->user()->isSuperAdmin()
            ? Branch::query()->select('id') : $request->user()->branchAccess()->select('branches.id'))
            ->orderBy('code')->get(['id', 'code', 'name']);

        return $this->success(['accounts' => $accounts, 'adjustment_accounts' => $adjustmentAccounts, 'base_currency_id' => DB::table('company_profile')->value('base_currency_id'), 'branches' => $branches]);
    }

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('accounting.bank-reconciliation.view');
        $query = BankStatementImport::query()->with(['bankAccount:id,account_code,account_name,cash_bank_type', 'branch:id,code,name'])
            ->withCount(['lines', 'lines as matched_lines_count' => fn ($q) => $q->whereNotNull('matched_journal_line_id')])
            ->latest('statement_end_date')->latest('id');
        if (! $request->user()->isSuperAdmin()) {
            $query->whereIn('branch_id', $request->user()->branchAccess()->select('branches.id'));
        }

        return $this->success($query->paginate(min(max($request->integer('per_page', 25), 1), 100)));
    }

    public function import(Request $request): JsonResponse
    {
        Gate::authorize('accounting.bank-reconciliation.import');
        $data = $request->validate([
            'bank_account_id' => ['required', 'integer', 'exists:chart_of_accounts,id'],
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'statement_start_date' => ['required', 'date'],
            'statement_end_date' => ['required', 'date', 'after_or_equal:statement_start_date'],
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:10240'],
        ]);
        abort_unless($request->user()->isSuperAdmin() || $request->user()->canAccessBranch((int) $data['branch_id']), 403);
        $account = ChartOfAccount::query()->findOrFail($data['bank_account_id']);
        if (! $account->isPostable() || $account->account_type !== 'ASSET' || $account->normal_balance !== 'DEBIT' || ! in_array($account->cash_bank_type, ['CASH', 'BANK'], true)) {
            throw ValidationException::withMessages(['bank_account_id' => 'Pilih akun Kas/Bank aktif yang merupakan leaf account.']);
        }

        $handle = fopen($data['file']->getRealPath(), 'rb');
        if ($handle === false) {
            throw ValidationException::withMessages(['file' => 'File CSV tidak dapat dibaca.']);
        }
        try {
            $header = fgetcsv($handle);
            $header = is_array($header) ? array_map(fn ($value) => strtolower(trim((string) $value)), $header) : [];
            $required = ['transaction_date', 'description', 'amount'];
            if (array_diff($required, $header) !== []) {
                throw ValidationException::withMessages(['file' => 'Header CSV wajib memuat transaction_date, description, amount. Kolom reference dan running_balance bersifat opsional.']);
            }
            $rows = [];
            $lineNumber = 1;
            while (($values = fgetcsv($handle)) !== false) {
                $lineNumber++;
                if ($values === [null] || (count($values) === 1 && trim((string) $values[0]) === '')) {
                    continue;
                }
                if (count($values) !== count($header)) {
                    throw ValidationException::withMessages(['file' => "Jumlah kolom CSV tidak sesuai pada baris {$lineNumber}."]);
                }
                $row = array_combine($header, array_map(fn ($value) => trim((string) $value), $values));
                try {
                    $date = Carbon::parse($row['transaction_date'])->toDateString();
                } catch (Throwable) {
                    throw ValidationException::withMessages(['file' => "Tanggal tidak valid pada baris {$lineNumber}."]);
                }
                if ($date < $data['statement_start_date'] || $date > $data['statement_end_date']) {
                    throw ValidationException::withMessages(['file' => "Tanggal transaksi di luar periode pada baris {$lineNumber}."]);
                }
                $amount = $row['amount'];
                if (! is_numeric($amount) || preg_match('/^-?\d+(\.\d{1,4})?$/', $amount) !== 1 || bccomp($amount, '0', 4) === 0) {
                    throw ValidationException::withMessages(['file' => "Amount harus angka non-zero dengan maksimal 4 desimal pada baris {$lineNumber}."]);
                }
                $balance = $row['running_balance'] ?? '';
                if ($balance !== '' && (! is_numeric($balance) || preg_match('/^-?\d+(\.\d{1,4})?$/', $balance) !== 1)) {
                    throw ValidationException::withMessages(['file' => "Running balance tidak valid pada baris {$lineNumber}."]);
                }
                $description = trim($row['description']);
                if ($description === '' || mb_strlen($description) > 500) {
                    throw ValidationException::withMessages(['file' => "Description wajib diisi dan maksimal 500 karakter pada baris {$lineNumber}."]);
                }
                $reference = trim($row['reference'] ?? '');
                $normalizedAmount = $this->normalizeDecimal($amount);
                $normalizedBalance = $balance === '' ? null : $this->normalizeDecimal($balance);
                $fingerprint = hash('sha256', implode('|', [$date, $description, $reference, $normalizedAmount, $normalizedBalance ?? '']));
                $rows[] = ['_sequence' => count($rows), 'transaction_date' => $date, 'description' => $description, 'reference' => $reference ?: null, 'amount' => $normalizedAmount, 'running_balance' => $normalizedBalance, 'fingerprint' => $fingerprint];
                if (count($rows) > 5000) {
                    throw ValidationException::withMessages(['file' => 'Maksimal 5.000 transaksi per file.']);
                }
            }
        } finally {
            fclose($handle);
        }
        if ($rows === []) {
            throw ValidationException::withMessages(['file' => 'File tidak memiliki transaksi.']);
        }
        $fingerprints = array_column($rows, 'fingerprint');
        if (count(array_unique($fingerprints)) !== count($fingerprints)) {
            throw ValidationException::withMessages(['file' => 'File memuat transaksi duplikat dengan data identik.']);
        }

        $balanceRows = $rows;
        usort($balanceRows, fn (array $a, array $b): int => [$a['transaction_date'], $a['_sequence']] <=> [$b['transaction_date'], $b['_sequence']]);
        $hasBalances = count(array_filter($balanceRows, fn (array $row): bool => $row['running_balance'] !== null));
        if ($hasBalances !== 0 && $hasBalances !== count($balanceRows)) {
            throw ValidationException::withMessages(['file' => 'Kolom running_balance harus terisi untuk seluruh transaksi atau dikosongkan seluruhnya.']);
        }
        $openingBalance = null;
        $closingBalance = null;
        if ($hasBalances > 0) {
            foreach ($balanceRows as $index => $balanceRow) {
                if ($index > 0) {
                    $expected = bcadd((string) $balanceRows[$index - 1]['running_balance'], (string) $balanceRow['amount'], 4);
                    if (bccomp($expected, (string) $balanceRow['running_balance'], 4) !== 0) {
                        $lineNumber = $balanceRow['_sequence'] + 2;
                        throw ValidationException::withMessages(['file' => "Running balance tidak berkesinambungan pada baris {$lineNumber}."]);
                    }
                }
            }
            $first = $balanceRows[0];
            $openingBalance = bcsub((string) $first['running_balance'], (string) $first['amount'], 4);
            $closingBalance = (string) $balanceRows[count($balanceRows) - 1]['running_balance'];
        }
        foreach ($rows as &$row) {
            unset($row['_sequence']);
        }
        unset($row);

        $batch = DB::transaction(function () use ($request, $data, $rows, $fingerprints, $openingBalance, $closingBalance): BankStatementImport {
            // Serialize imports per bank account so overlapping periods and duplicate files cannot race.
            $lockedAccount = ChartOfAccount::query()->lockForUpdate()->findOrFail($data['bank_account_id']);
            abort_unless($lockedAccount->isPostable() && $lockedAccount->account_type === 'ASSET' && $lockedAccount->normal_balance === 'DEBIT' && in_array($lockedAccount->cash_bank_type, ['CASH', 'BANK'], true), 422, 'Pilih akun Kas/Bank aktif yang merupakan leaf account.');

            $overlappingPeriod = BankStatementImport::query()->where('bank_account_id', $lockedAccount->id)->where('branch_id', $data['branch_id'])
                ->whereDate('statement_start_date', '<=', $data['statement_end_date'])->whereDate('statement_end_date', '>=', $data['statement_start_date'])->exists();
            if ($overlappingPeriod) {
                throw ValidationException::withMessages(['statement_start_date' => 'Periode rekening koran untuk akun dan cabang ini bertumpang tindih dengan batch yang sudah ada.']);
            }
            $alreadyImported = BankStatementLine::query()->whereIn('fingerprint', $fingerprints)
                ->whereHas('import', fn ($q) => $q->where('bank_account_id', $lockedAccount->id))->exists();
            if ($alreadyImported) {
                throw ValidationException::withMessages(['file' => 'Sebagian transaksi sudah pernah diimpor untuk akun Kas/Bank ini.']);
            }

            $batch = BankStatementImport::query()->create([
                'bank_account_id' => $data['bank_account_id'], 'branch_id' => $data['branch_id'],
                'statement_start_date' => $data['statement_start_date'], 'statement_end_date' => $data['statement_end_date'],
                'file_name' => mb_substr($data['file']->getClientOriginalName(), 0, 255), 'row_count' => count($rows), 'opening_balance' => $openingBalance, 'closing_balance' => $closingBalance,
                'created_by' => $request->user()->id,
            ]);
            foreach ($rows as $row) {
                $batch->lines()->create($row + ['bank_account_id' => $batch->bank_account_id]);
            }
            $this->audit($request, $batch, 'imported', 'bank_statement_import', $batch->id, ['file_name' => $batch->file_name, 'row_count' => $batch->row_count, 'opening_balance' => $openingBalance, 'closing_balance' => $closingBalance]);

            return $batch->load(['bankAccount:id,account_code,account_name', 'branch:id,code,name']);
        });

        return $this->success($batch, 201);
    }

    public function show(Request $request, BankStatementImport $bankStatementImport): JsonResponse
    {
        Gate::authorize('accounting.bank-reconciliation.view');
        $this->authorizeBranch($request, $bankStatementImport);
        $batch = $bankStatementImport->load(['bankAccount:id,account_code,account_name,cash_bank_type', 'branch:id,code,name', 'lines.matchedJournalLine.journalEntry:id,journal_no,journal_date,description,status']);
        $batch->setAttribute('balance_reconciliation', $batch->status === 'closed' && $batch->closing_snapshot !== null ? $batch->closing_snapshot : $this->balanceReconciliation($batch));

        return $this->success($batch);
    }

    public function candidates(Request $request, BankStatementLine $bankStatementLine): JsonResponse
    {
        Gate::authorize('accounting.bank-reconciliation.view');
        $line = $bankStatementLine->load('import');
        $this->authorizeBranch($request, $line->import);
        abort_if($line->matched_journal_line_id !== null, 409, 'Transaksi bank sudah dicocokkan.');
        $signedAmount = (string) $line->amount;
        $query = JournalLine::query()->with(['journalEntry:id,journal_no,journal_date,description,status'])
            ->where('account_id', $line->import->bank_account_id)->where('branch_id', $line->import->branch_id)
            ->whereNotIn('id', BankStatementLine::query()->whereNotNull('matched_journal_line_id')->select('matched_journal_line_id'))
            ->where(function ($query) use ($line): void {
                $query->whereHas('journalEntry', fn ($q) => $q->where('status', 'posted')->whereDate('journal_date', $line->transaction_date->toDateString()))
                    ->orWhereIn('id', BankReconciliationCarryForward::query()->where('bank_account_id', $line->import->bank_account_id)
                        ->where('branch_id', $line->import->branch_id)->whereNull('cleared_by_statement_line_id')
                        ->whereHas('sourceImport', fn ($source) => $source->where('status', 'closed')->whereDate('statement_end_date', '<', $line->import->statement_start_date))
                        ->select('journal_line_id'));
            });
        $candidates = $query->get()->filter(function (JournalLine $journalLine) use ($signedAmount): bool {
            $ledgerAmount = bcsub((string) ($journalLine->base_debit ?? '0'), (string) ($journalLine->base_credit ?? '0'), 4);

            return bccomp($ledgerAmount, $signedAmount, 4) === 0;
        })->values();

        return $this->success($candidates);
    }

    public function match(Request $request, BankStatementLine $bankStatementLine): JsonResponse
    {
        Gate::authorize('accounting.bank-reconciliation.match');
        $data = $request->validate(['journal_line_id' => ['required', 'integer', 'exists:journal_lines,id']]);
        $line = DB::transaction(function () use ($request, $bankStatementLine, $data): BankStatementLine {
            $statementLine = BankStatementLine::query()->lockForUpdate()->findOrFail($bankStatementLine->id);
            $batch = BankStatementImport::query()->lockForUpdate()->findOrFail($statementLine->bank_statement_import_id);
            $this->authorizeBranch($request, $batch);
            abort_if($batch->status !== 'open' || $statementLine->matched_journal_line_id !== null, 409, 'Import sudah ditutup atau transaksi sudah dicocokkan.');
            $journalLine = JournalLine::query()->with('journalEntry')->lockForUpdate()->findOrFail($data['journal_line_id']);
            if ($journalLine->account_id !== $batch->bank_account_id || $journalLine->branch_id !== $batch->branch_id || $journalLine->journalEntry?->status !== 'posted') {
                throw ValidationException::withMessages(['journal_line_id' => 'Jurnal harus posted, pada akun Kas/Bank dan cabang yang sama.']);
            }
            $isCarryForward = BankReconciliationCarryForward::query()->where('journal_line_id', $journalLine->id)
                ->where('bank_account_id', $batch->bank_account_id)->where('branch_id', $batch->branch_id)
                ->whereNull('cleared_by_statement_line_id')
                ->whereHas('sourceImport', fn ($source) => $source->where('status', 'closed')->whereDate('statement_end_date', '<', $batch->statement_start_date))->exists();
            if (! $isCarryForward && $journalLine->journalEntry->journal_date->toDateString() !== $statementLine->transaction_date->toDateString()) {
                throw ValidationException::withMessages(['journal_line_id' => 'Tanggal jurnal harus sama dengan tanggal mutasi bank, kecuali untuk outstanding carry-forward periode sebelumnya.']);
            }
            $ledgerAmount = bcsub((string) ($journalLine->base_debit ?? '0'), (string) ($journalLine->base_credit ?? '0'), 4);
            if (bccomp($ledgerAmount, (string) $statementLine->amount, 4) !== 0) {
                throw ValidationException::withMessages(['journal_line_id' => 'Nilai transaksi bank dan jurnal tidak sama.']);
            }
            if (BankStatementLine::query()->where('matched_journal_line_id', $journalLine->id)->exists()) {
                throw ValidationException::withMessages(['journal_line_id' => 'Baris jurnal sudah dicocokkan dengan mutasi bank lain.']);
            }
            $statementLine->update(['matched_journal_line_id' => $journalLine->id, 'matched_by' => $request->user()->id, 'matched_at' => now()]);
            $clearedCarryForward = BankReconciliationCarryForward::query()->where('journal_line_id', $journalLine->id)->whereNull('cleared_by_statement_line_id')->first();
            if ($clearedCarryForward) {
                $clearedCarryForward->update(['cleared_by_statement_line_id' => $statementLine->id, 'cleared_at' => $statementLine->transaction_date]);
                $this->audit($request, $batch, 'carry_forward_cleared', 'bank_reconciliation_carry_forward', $clearedCarryForward->id, ['journal_line_id' => $journalLine->id, 'source_import_id' => $clearedCarryForward->source_import_id, 'cleared_at' => $statementLine->transaction_date->toDateString()], $statementLine);
            }
            $this->audit($request, $batch, 'matched', 'bank_statement_line', $statementLine->id, ['journal_line_id' => $journalLine->id, 'journal_entry_id' => $journalLine->journal_entry_id, 'amount' => $statementLine->amount], $statementLine);
            $matched = $batch->lines()->whereNotNull('matched_journal_line_id')->count();
            $batch->update(['matched_count' => $matched]);

            return $statementLine->load('matchedJournalLine.journalEntry:id,journal_no,journal_date,description,status');
        }, 3);

        return $this->success($line);
    }

    public function adjust(Request $request, BankStatementLine $bankStatementLine, DocumentNumberService $numberService): JsonResponse
    {
        Gate::authorize('accounting.bank-reconciliation.adjust');
        $data = $request->validate([
            'adjustment_type' => ['required', 'in:bank_fee,bank_interest'],
            'account_id' => ['required', 'integer', 'exists:chart_of_accounts,id'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $result = DB::transaction(function () use ($request, $bankStatementLine, $numberService, $data): BankStatementLine {
            $line = BankStatementLine::query()->lockForUpdate()->findOrFail($bankStatementLine->id);
            $batch = BankStatementImport::query()->lockForUpdate()->findOrFail($line->bank_statement_import_id);
            $this->authorizeBranch($request, $batch);
            abort_if($batch->status !== 'open' || $line->matched_journal_line_id !== null, 409, 'Mutasi sudah dicocokkan atau rekonsiliasi sudah ditutup.');

            $isFee = $data['adjustment_type'] === 'bank_fee';
            if (($isFee && bccomp((string) $line->amount, '0', 4) >= 0) || (! $isFee && bccomp((string) $line->amount, '0', 4) <= 0)) {
                throw ValidationException::withMessages(['adjustment_type' => $isFee ? 'Biaya bank harus merupakan transaksi keluar (amount negatif).' : 'Pendapatan bunga harus merupakan transaksi masuk (amount positif).']);
            }
            $baseCurrencyId = (int) (DB::table('company_profile')->value('base_currency_id') ?? 0);
            if ($baseCurrencyId <= 0) {
                throw ValidationException::withMessages(['currency_id' => 'Mata uang dasar perusahaan belum dikonfigurasi.']);
            }
            $account = ChartOfAccount::query()->findOrFail($data['account_id']);
            $expectedType = $isFee ? 'EXPENSE' : 'REVENUE';
            $expectedBalance = $isFee ? 'DEBIT' : 'CREDIT';
            if (! $account->isPostable() || $account->account_type !== $expectedType || $account->normal_balance !== $expectedBalance) {
                throw ValidationException::withMessages(['account_id' => "Akun penyesuaian harus COA {$expectedType} aktif, leaf, dengan normal balance {$expectedBalance}."]);
            }
            $date = $line->transaction_date->toDateString();
            $period = FinancialPeriod::query()->where('status', 'open')->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date)->lockForUpdate()->first();
            if (! $period) {
                throw ValidationException::withMessages(['transaction_date' => 'Tidak ditemukan periode keuangan terbuka untuk tanggal transaksi bank.']);
            }
            $currency = Currency::query()->findOrFail($baseCurrencyId);
            try {
                $journalNo = $numberService->next('journal_entry', (int) $batch->branch_id, Carbon::parse($date));
            } catch (\RuntimeException|\InvalidArgumentException) {
                throw ValidationException::withMessages(['journal_no' => 'Sequence journal_entry aktif belum dikonfigurasi untuk cabang dan tahun fiskal.']);
            }
            $amount = ltrim((string) $line->amount, '-');
            $now = now();
            $entry = JournalEntry::query()->create([
                'journal_no' => $journalNo, 'branch_id' => $batch->branch_id, 'period_id' => $period->id,
                'journal_date' => $date, 'description' => ($isFee ? 'Biaya bank: ' : 'Pendapatan bunga bank: ').$line->description,
                'currency_id' => $baseCurrencyId, 'exchange_rate' => '1.00000000', 'status' => 'posted',
                'source_type' => 'bank_reconciliation_adjustment', 'source_id' => $line->id,
                'posted_at' => $now, 'created_by' => $request->user()->id, 'updated_by' => $request->user()->id,
            ]);
            $bankDebit = ! $isFee;
            $rows = [
                ['account_id' => $batch->bank_account_id, 'debit' => $bankDebit ? $amount : '0.0000', 'credit' => $bankDebit ? '0.0000' : $amount, 'description' => 'Mutasi bank '.$line->description],
                ['account_id' => $account->id, 'debit' => $bankDebit ? '0.0000' : $amount, 'credit' => $bankDebit ? $amount : '0.0000', 'description' => $data['reason']],
            ];
            $bankJournalLine = null;
            foreach ($rows as $index => $row) {
                $journalLine = JournalLine::query()->create([
                    'journal_entry_id' => $entry->id, 'line_no' => $index + 1, 'account_id' => $row['account_id'],
                    'branch_id' => $batch->branch_id, 'currency_id' => $baseCurrencyId,
                    'foreign_debit' => $row['debit'], 'foreign_credit' => $row['credit'],
                    'base_debit' => $row['debit'], 'base_credit' => $row['credit'], 'description' => $row['description'],
                    'created_by' => $request->user()->id, 'updated_by' => $request->user()->id,
                ]);
                if ($index === 0) {
                    $bankJournalLine = $journalLine;
                }
            }
            $line->update([
                'matched_journal_line_id' => $bankJournalLine->id, 'matched_by' => $request->user()->id, 'matched_at' => $now,
                'adjustment_type' => $data['adjustment_type'], 'adjustment_account_id' => $account->id,
                'adjustment_reason' => $data['reason'], 'adjusted_by' => $request->user()->id, 'adjusted_at' => $now,
            ]);
            $batch->update(['matched_count' => $batch->lines()->whereNotNull('matched_journal_line_id')->count()]);
            $this->audit($request, $batch, 'adjusted', 'bank_statement_line', $line->id, ['adjustment_type' => $data['adjustment_type'], 'adjustment_account_id' => $account->id, 'adjustment_reason' => $data['reason'], 'journal_entry_id' => $entry->id], $line);
            OutboxMessage::query()->create([
                'event_id' => (string) Str::uuid(), 'event_type' => 'BankReconciliationAdjustmentPosted',
                'aggregate_type' => 'bank_statement_line', 'aggregate_id' => (string) $line->id,
                'payload' => ['statement_line_id' => $line->id, 'journal_entry_id' => $entry->id, 'journal_no' => $journalNo, 'adjustment_type' => $data['adjustment_type']],
                'occurred_at' => $now, 'available_at' => $now,
            ]);

            return $line->load('matchedJournalLine.journalEntry:id,journal_no,journal_date,description,status');
        }, 3);

        return $this->success($result, 201);
    }

    public function close(Request $request, BankStatementImport $bankStatementImport): JsonResponse
    {
        Gate::authorize('accounting.bank-reconciliation.close');
        $batch = DB::transaction(function () use ($request, $bankStatementImport): BankStatementImport {
            $batch = BankStatementImport::query()->lockForUpdate()->findOrFail($bankStatementImport->id);
            $this->authorizeBranch($request, $batch);
            abort_if($batch->status !== 'open', 409, 'Rekonsiliasi sudah ditutup.');
            $unmatched = $batch->lines()->whereNull('matched_journal_line_id')->count();
            if ($unmatched > 0) {
                throw ValidationException::withMessages(['reconciliation' => "Masih ada {$unmatched} transaksi bank yang belum dicocokkan."]);
            }
            if ($batch->opening_balance === null || $batch->closing_balance === null) {
                throw ValidationException::withMessages(['reconciliation' => 'Saldo awal dan saldo akhir rekening koran wajib tersedia. Impor ulang CSV dengan running_balance lengkap sebelum menutup rekonsiliasi.']);
            }
            $summary = $this->balanceReconciliation($batch);
            if (bccomp((string) $summary['adjusted_opening_balance_difference'], '0.0000', 4) !== 0) {
                throw ValidationException::withMessages(['reconciliation' => 'Saldo awal rekening koran ditambah outstanding carry-forward tidak sama dengan saldo awal GL. Periksa saldo awal atau outstanding periode sebelumnya.']);
            }
            if (bccomp((string) $summary['adjusted_closing_balance_difference'], '0.0000', 4) !== 0) {
                throw ValidationException::withMessages(['reconciliation' => 'Saldo akhir belum seimbang setelah memperhitungkan outstanding GL dan carry-forward. Periksa transaksi yang belum dicocokkan atau jurnal yang belum diposting.']);
            }
            $outstandingIds = $summary['carry_forward_journal_line_ids'];
            foreach ($outstandingIds as $journalLineId) {
                BankReconciliationCarryForward::query()->firstOrCreate(
                    ['journal_line_id' => $journalLineId],
                    ['bank_account_id' => $batch->bank_account_id, 'branch_id' => $batch->branch_id, 'source_import_id' => $batch->id]
                );
            }
            $batch->update(['status' => 'closed', 'matched_count' => $batch->row_count, 'closed_at' => now(), 'closed_by' => $request->user()->id, 'closing_snapshot' => $summary]);
            $this->audit($request, $batch, 'closed', 'bank_statement_import', $batch->id, ['closing_snapshot' => $summary]);

            return $batch->load(['bankAccount:id,account_code,account_name', 'branch:id,code,name']);
        }, 3);

        return $this->success($batch);
    }

    public function auditTrail(Request $request, BankStatementImport $bankStatementImport): JsonResponse
    {
        Gate::authorize('accounting.bank-reconciliation.view');
        $this->authorizeBranch($request, $bankStatementImport);
        $events = BankReconciliationAuditEvent::query()->with('actor:id,name')
            ->where('bank_statement_import_id', $bankStatementImport->id)->orderByDesc('occurred_at')->orderByDesc('id')->paginate(100);

        return $this->success($events);
    }

    public function exceptions(Request $request, BankStatementImport $bankStatementImport): JsonResponse
    {
        Gate::authorize('accounting.bank-reconciliation.view');
        $this->authorizeBranch($request, $bankStatementImport);
        $batch = $bankStatementImport;
        $unmatchedStatement = $batch->lines()->whereNull('matched_journal_line_id')->orderBy('transaction_date')->get(['id', 'transaction_date', 'description', 'reference', 'amount']);
        $matchedIds = BankStatementLine::query()->whereNotNull('matched_journal_line_id')->select('matched_journal_line_id');
        $unmatchedLedger = JournalLine::query()->with('journalEntry:id,journal_no,journal_date,description,status')
            ->where('account_id', $batch->bank_account_id)->where('branch_id', $batch->branch_id)->whereNotIn('id', $matchedIds)
            ->whereHas('journalEntry', fn ($query) => $query->where('status', 'posted')->whereBetween('journal_date', [$batch->statement_start_date, $batch->statement_end_date]))
            ->orderBy('id')->get(['id', 'journal_entry_id', 'base_debit', 'base_credit', 'description']);
        $balance = $batch->status === 'closed' && $batch->closing_snapshot !== null ? $batch->closing_snapshot : $this->balanceReconciliation($batch);

        return $this->success([
            'unmatched_statement_lines' => $unmatchedStatement,
            'unmatched_ledger_lines' => $unmatchedLedger,
            'opening_balance_difference' => $balance['opening_balance_difference'] ?? null,
            'adjusted_opening_balance_difference' => $balance['adjusted_opening_balance_difference'] ?? null,
            'closing_balance_difference' => $balance['closing_balance_difference'] ?? null,
            'adjusted_closing_balance_difference' => $balance['adjusted_closing_balance_difference'] ?? null,
            'carry_forward_count' => $balance['carry_forward_count'] ?? 0,
        ]);
    }

    private function audit(Request $request, BankStatementImport $batch, string $eventType, string $entityType, int $entityId, array $details = [], ?BankStatementLine $line = null): void
    {
        BankReconciliationAuditEvent::query()->create([
            'bank_statement_import_id' => $batch->id,
            'bank_statement_line_id' => $line?->id,
            'actor_id' => $request->user()->id,
            'event_type' => $eventType,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'details' => $details,
            'occurred_at' => now(),
        ]);
    }

    private function balanceReconciliation(BankStatementImport $batch): array
    {
        $baseQuery = JournalLine::query()->where('account_id', $batch->bank_account_id)->where('branch_id', $batch->branch_id);
        $opening = (string) ((clone $baseQuery)->whereHas('journalEntry', fn ($query) => $query->where('status', 'posted')->whereDate('journal_date', '<', $batch->statement_start_date))->selectRaw('COALESCE(SUM(base_debit - base_credit), 0) as balance')->value('balance') ?? '0.0000');
        $closing = (string) ((clone $baseQuery)->whereHas('journalEntry', fn ($query) => $query->where('status', 'posted')->whereDate('journal_date', '<=', $batch->statement_end_date))->selectRaw('COALESCE(SUM(base_debit - base_credit), 0) as balance')->value('balance') ?? '0.0000');
        $matchedIds = BankStatementLine::query()->whereNotNull('matched_journal_line_id')->select('matched_journal_line_id');
        $periodOutstanding = JournalLine::query()->with(['journalEntry:id,journal_no,journal_date,description,status'])
            ->where('account_id', $batch->bank_account_id)->where('branch_id', $batch->branch_id)
            ->whereNotIn('id', $matchedIds)
            ->whereHas('journalEntry', fn ($query) => $query->where('status', 'posted')->whereBetween('journal_date', [$batch->statement_start_date, $batch->statement_end_date]))
            ->orderBy('id')->get(['id', 'journal_entry_id', 'base_debit', 'base_credit', 'description']);
        $carryAtOpening = BankReconciliationCarryForward::query()->with(['journalLine.journalEntry:id,journal_no,journal_date,description,status'])
            ->where('bank_account_id', $batch->bank_account_id)->where('branch_id', $batch->branch_id)
            ->whereHas('sourceImport', fn ($query) => $query->where('status', 'closed')->whereDate('statement_end_date', '<', $batch->statement_start_date))
            ->where(function ($query) use ($batch): void {
                $query->whereNull('cleared_at')->orWhereDate('cleared_at', '>=', $batch->statement_start_date);
            })->get();
        $carryAtClosing = $carryAtOpening->filter(fn (BankReconciliationCarryForward $item): bool => $item->cleared_at === null || $item->cleared_at->toDateString() > $batch->statement_end_date->toDateString());
        $openingCarryNet = (string) $carryAtOpening->reduce(
            fn (string $carry, BankReconciliationCarryForward $item): string => bcadd($carry, bcsub((string) $item->journalLine->base_debit, (string) $item->journalLine->base_credit, 4), 4), '0.0000'
        );
        $carryClosingNet = (string) $carryAtClosing->reduce(
            fn (string $carry, BankReconciliationCarryForward $item): string => bcadd($carry, bcsub((string) $item->journalLine->base_debit, (string) $item->journalLine->base_credit, 4), 4), '0.0000'
        );
        $outstandingLedger = $carryAtClosing->map(fn (BankReconciliationCarryForward $item): JournalLine => $item->journalLine)->concat($periodOutstanding)->unique('id')->values();
        $statementOutstanding = $batch->lines()->whereNull('matched_journal_line_id')->selectRaw('COUNT(*) as count, COALESCE(SUM(amount), 0) as net_amount')->first();
        $periodOutstandingNet = (string) $periodOutstanding->reduce(
            fn (string $carry, JournalLine $line): string => bcadd($carry, bcsub((string) $line->base_debit, (string) $line->base_credit, 4), 4), '0.0000'
        );
        $ledgerOutstandingNet = bcadd($periodOutstandingNet, $carryClosingNet, 4);
        $openingDifference = $batch->opening_balance === null ? null : bcsub((string) $batch->opening_balance, $opening, 4);
        $adjustedOpeningDifference = $batch->opening_balance === null ? null : bcsub(bcadd((string) $batch->opening_balance, $openingCarryNet, 4), $opening, 4);
        $adjustedClosing = $batch->closing_balance === null ? null : bcadd((string) $batch->closing_balance, $ledgerOutstandingNet, 4);
        $adjustedClosingDifference = $adjustedClosing === null ? null : bcsub($adjustedClosing, $closing, 4);

        return [
            'statement_opening_balance' => $batch->opening_balance,
            'statement_closing_balance' => $batch->closing_balance,
            'ledger_opening_balance' => $opening,
            'ledger_closing_balance' => $closing,
            'ledger_period_net' => bcsub($closing, $opening, 4),
            'closing_balance_difference' => $batch->closing_balance === null ? null : bcsub((string) $batch->closing_balance, $closing, 4),
            'opening_balance_difference' => $openingDifference,
            'opening_carry_forward_net_amount' => $openingCarryNet,
            'adjusted_opening_balance_difference' => $adjustedOpeningDifference,
            'ledger_outstanding_net_amount' => $ledgerOutstandingNet,
            'period_outstanding_net_amount' => $periodOutstandingNet,
            'carry_forward_closing_net_amount' => $carryClosingNet,
            'carry_forward_count' => $carryAtClosing->count(),
            'carry_forward_journal_line_ids' => $outstandingLedger->pluck('id')->all(),
            'adjusted_statement_closing_balance' => $adjustedClosing,
            'adjusted_closing_balance_difference' => $adjustedClosingDifference,
            'statement_outstanding_count' => (int) ($statementOutstanding->count ?? 0),
            'statement_outstanding_net_amount' => (string) ($statementOutstanding->net_amount ?? '0.0000'),
            'ledger_outstanding' => $outstandingLedger,
        ];
    }

    private function normalizeDecimal(string $value): string
    {
        $negative = str_starts_with($value, '-');
        $unsigned = ltrim($value, '+-');
        [$whole, $fraction] = array_pad(explode('.', $unsigned, 2), 2, '');
        $whole = ltrim($whole, '0') ?: '0';
        $normalized = $whole.'.'.str_pad($fraction, 4, '0');

        return $negative && bccomp($normalized, '0.0000', 4) !== 0 ? '-'.$normalized : $normalized;
    }

    private function authorizeBranch(Request $request, BankStatementImport $batch): void
    {
        abort_unless($request->user()->isSuperAdmin() || $request->user()->canAccessBranch((int) $batch->branch_id), 403);
    }

    private function success(mixed $data, int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $data, 'meta' => ['timestamp' => now()->toISOString()]], $status);
    }
}
