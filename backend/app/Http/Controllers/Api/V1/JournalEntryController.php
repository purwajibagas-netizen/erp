<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ChartOfAccount;
use App\Models\Currency;
use App\Models\FinancialPeriod;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class JournalEntryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('accounting.journals.view');
        $query = JournalEntry::query()->with(['period:id,period_code', 'currency:id,code,name'])
            ->withSum('lines as total_debit', 'base_debit')->withSum('lines as total_credit', 'base_credit')
            ->latest('journal_date')->latest('id');
        if ($request->filled('search')) {
            $search = trim((string) $request->query('search'));
            $query->where(fn ($q) => $q->where('journal_no', 'like', "%{$search}%")->orWhere('description', 'like', "%{$search}%"));
        }
        if ($request->filled('status')) $query->where('status', $request->query('status'));
        if ($request->filled('period_id')) $query->where('period_id', $request->integer('period_id'));
        $rows = $query->paginate(min(max($request->integer('per_page', 20), 1), 100));
        return $this->success($rows->items(), ['current_page' => $rows->currentPage(), 'per_page' => $rows->perPage(), 'last_page' => $rows->lastPage(), 'total' => $rows->total()]);
    }

    public function options(): JsonResponse
    {
        Gate::authorize('accounting.journals.view');
        return $this->success([
            'accounts' => ChartOfAccount::query()->where('is_active', true)->whereDoesntHave('children')->orderBy('account_code')->get(['id', 'account_code', 'account_name', 'account_type']),
            'periods' => FinancialPeriod::query()->where('status', 'open')->orderByDesc('start_date')->get(['id', 'period_code', 'start_date', 'end_date']),
            'currencies' => Currency::query()->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name', 'decimal_places']),
            'base_currency_id' => DB::table('company_profile')->value('base_currency_id'),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('accounting.journals.manage');
        $data = $request->validate([
            'journal_date' => ['required', 'date'],
            'period_id' => ['required', 'integer', 'exists:financial_periods,id'],
            'currency_id' => ['required', 'integer', 'exists:currencies,id'],
            'exchange_rate' => ['nullable', 'numeric', 'gt:0', 'decimal:0,8'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'description' => ['nullable', 'string', 'max:5000'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.account_id' => ['required', 'integer', 'exists:chart_of_accounts,id'],
            'lines.*.debit' => ['required', 'numeric', 'min:0', 'decimal:0,4'],
            'lines.*.credit' => ['required', 'numeric', 'min:0', 'decimal:0,4'],
            'lines.*.description' => ['nullable', 'string', 'max:2000'],
        ]);

        $date = now()->parse($data['journal_date'])->toDateString();
        $period = FinancialPeriod::query()->findOrFail($data['period_id']);
        if ($period->status !== 'open' || $date < $period->start_date->toDateString() || $date > $period->end_date->toDateString()) {
            throw ValidationException::withMessages(['period_id' => 'Tanggal jurnal harus berada dalam periode keuangan yang terbuka.']);
        }
        $currency = Currency::query()->findOrFail($data['currency_id']);
        if (! $currency->is_active) throw ValidationException::withMessages(['currency_id' => 'Mata uang tidak aktif.']);

        $accountIds = collect($data['lines'])->pluck('account_id')->unique();
        $accounts = ChartOfAccount::query()->whereIn('id', $accountIds)->where('is_active', true)->whereDoesntHave('children')->get()->keyBy('id');
        if ($accounts->count() !== $accountIds->count()) throw ValidationException::withMessages(['lines' => 'Setiap baris harus menggunakan akun COA aktif yang dapat diposting (leaf account).']);

        $debit = '0.0000'; $credit = '0.0000';
        foreach ($data['lines'] as $index => $line) {
            $d = number_format((float) $line['debit'], 4, '.', '');
            $c = number_format((float) $line['credit'], 4, '.', '');
            if ((bccomp($d, '0', 4) > 0 && bccomp($c, '0', 4) > 0) || (bccomp($d, '0', 4) === 0 && bccomp($c, '0', 4) === 0)) {
                throw ValidationException::withMessages(["lines.{$index}.debit" => 'Isi debit atau kredit saja pada setiap baris.']);
            }
            $debit = bcadd($debit, $d, 4); $credit = bcadd($credit, $c, 4);
        }
        if (bccomp($debit, $credit, 4) !== 0) throw ValidationException::withMessages(['lines' => 'Total debit dan kredit harus seimbang.']);

        $baseCurrencyId = DB::table('company_profile')->value('base_currency_id');
        $isBaseCurrency = $baseCurrencyId !== null && (int) $baseCurrencyId === (int) $currency->id;
        if ($baseCurrencyId !== null && ! $isBaseCurrency && empty($data['exchange_rate'])) {
            throw ValidationException::withMessages(['exchange_rate' => 'Kurs historis wajib disimpan untuk transaksi non-base currency.']);
        }
        // FX conversion is intentionally not calculated until the company approves the rate direction and rounding policy.
        $storedRate = $isBaseCurrency ? '1.00000000' : ($data['exchange_rate'] ?? null);

        $entry = DB::transaction(function () use ($data, $request, $date, $storedRate, $isBaseCurrency): JournalEntry {
            $entry = JournalEntry::query()->create([
                'branch_id' => $data['branch_id'] ?? null, 'period_id' => $data['period_id'],
                'journal_date' => $date, 'description' => $data['description'] ?? null,
                'currency_id' => $data['currency_id'], 'exchange_rate' => $storedRate,
                'status' => 'draft', 'created_by' => $request->user()?->id, 'updated_by' => $request->user()?->id,
            ]);
            foreach ($data['lines'] as $index => $line) {
                $debit = number_format((float) $line['debit'], 4, '.', '');
                $credit = number_format((float) $line['credit'], 4, '.', '');
                JournalLine::query()->create([
                    'journal_entry_id' => $entry->id, 'line_no' => $index + 1, 'account_id' => $line['account_id'],
                    'branch_id' => $data['branch_id'] ?? null, 'currency_id' => $data['currency_id'],
                    'foreign_debit' => $debit, 'foreign_credit' => $credit,
                    'base_debit' => $isBaseCurrency ? $debit : null,
                    'base_credit' => $isBaseCurrency ? $credit : null,
                    'description' => $line['description'] ?? null,
                    'created_by' => $request->user()?->id, 'updated_by' => $request->user()?->id,
                ]);
            }
            return $entry->load(['lines.account:id,account_code,account_name', 'period:id,period_code', 'currency:id,code']);
        });
        return $this->success($entry, status: 201);
    }

    private function success(mixed $data, array $pagination = [], int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $data, 'meta' => array_filter(['pagination' => $pagination ?: null, 'timestamp' => now()->toISOString()])], $status);
    }
}