<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ChartOfAccount;
use App\Models\FinancialPeriod;
use App\Models\JournalEntry;
use App\Models\User;
use App\Services\Accounting\JournalPostingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class JournalEntryController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('accounting.journals.view');
        $query = JournalEntry::query()->withCount('lines');
        if (!request()->user()->isSuperAdmin()) {
            $branchIds = request()->user()->branchAccess()->select('branches.id');
            $query->where(function ($scope) use ($branchIds): void {
                $scope->whereNull('branch_id')->orWhereIn('branch_id', $branchIds);
            });
        }
        $rows = $query->orderByDesc('journal_date')->orderByDesc('id')
            ->paginate(min(max((int) request('per_page', 25), 1), 100));

        return response()->json([
            'success' => true, 'data' => $rows->items(),
            'meta' => ['pagination' => [
                'current_page' => $rows->currentPage(), 'per_page' => $rows->perPage(),
                'last_page' => $rows->lastPage(), 'total' => $rows->total(),
            ], 'timestamp' => now()->toISOString()],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('accounting.journals.manage');
        $data = $request->validate([
            'journal_no' => ['required', 'string', 'max:64', 'unique:journal_entries,journal_no'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'period_id' => ['required', 'integer', 'exists:financial_periods,id'],
            'journal_date' => ['required', 'date_format:Y-m-d'],
            'description' => ['required', 'string', 'max:500'],
            'currency_id' => ['nullable', 'integer', 'exists:currencies,id'],
            'exchange_rate' => ['nullable', 'numeric', 'gt:0'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.account_id' => ['required', 'integer', 'exists:chart_of_accounts,id'],
            'lines.*.branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'lines.*.currency_id' => ['nullable', 'integer', 'exists:currencies,id'],
            'lines.*.foreign_debit' => ['nullable', 'numeric', 'min:0'],
            'lines.*.foreign_credit' => ['nullable', 'numeric', 'min:0'],
            'lines.*.base_debit' => ['required', 'numeric', 'min:0'],
            'lines.*.base_credit' => ['required', 'numeric', 'min:0'],
            'lines.*.description' => ['nullable', 'string', 'max:500'],
            'lines.*.customer_id' => ['nullable', 'integer'],
            'lines.*.supplier_id' => ['nullable', 'integer'],
        ]);

        $actor = $request->user();
        $period = FinancialPeriod::query()->findOrFail($data['period_id']);
        abort_if($period->status !== 'open', 422, 'Periode keuangan tidak terbuka.');
        abort_if($data['journal_date'] < $period->start_date->format('Y-m-d') || $data['journal_date'] > $period->end_date->format('Y-m-d'), 422, 'Tanggal jurnal di luar periode.');
        $branchId = $data['branch_id'] ?? null;
        if ($branchId !== null) {
            abort_unless($actor->canAccessBranch((int) $branchId), 403, 'Akses cabang tidak diizinkan.');
        }
        foreach ($data['lines'] as $line) {
            if ($branchId !== null && isset($line['branch_id']) && (int) $line['branch_id'] !== (int) $branchId) {
                abort(422, 'Cabang pada baris harus sama dengan cabang jurnal.');
            }
            if ($line['branch_id'] ?? $branchId) {
                abort_unless($actor->canAccessBranch((int) ($line['branch_id'] ?? $branchId)), 403, 'Akses cabang pada baris jurnal tidak diizinkan.');
            }
        }

        $entry = DB::transaction(function () use ($data): JournalEntry {
            $entry = JournalEntry::query()->create(collect($data)->except('lines')->all());
            foreach ($data['lines'] as $index => $line) {
                $entry->lines()->create(['line_no' => $index + 1] + $line);
            }
            return $entry->load(['lines.account', 'period', 'branch']);
        });

        return response()->json(['success' => true, 'data' => $entry, 'meta' => ['timestamp' => now()->toISOString()]], 201);
    }

    public function post(JournalEntry $journalEntry, JournalPostingService $service): JsonResponse
    {
        Gate::authorize('accounting.journals.post');
        abort_unless($journalEntry->branch_id === null || request()->user()->canAccessBranch((int) $journalEntry->branch_id), 403);
        return response()->json([
            'success' => true, 'data' => $service->post($journalEntry),
            'meta' => ['timestamp' => now()->toISOString()],
        ]);
    }

    public function reverse(Request $request, JournalEntry $journalEntry, JournalPostingService $service): JsonResponse
    {
        Gate::authorize('accounting.journals.reverse');
        abort_unless($journalEntry->branch_id === null || $request->user()->canAccessBranch((int) $journalEntry->branch_id), 403);
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'journal_no' => ['required', 'string', 'max:64', 'unique:journal_entries,journal_no'],
        ]);

        return response()->json([
            'success' => true,
            'data' => $service->reverse($journalEntry, $request->user(), $data['reason'], $data['journal_no']),
            'meta' => ['timestamp' => now()->toISOString()],
        ], 201);
    }
}
