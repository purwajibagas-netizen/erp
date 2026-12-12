<?php
namespace App\Http\Controllers\Api\V1;
use App\Http\Controllers\Controller;
use App\Models\ChartOfAccount;
use App\Models\JournalLine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
class GeneralLedgerController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        Gate::authorize('accounting.ledger.view');
        $data = $request->validate([
            'account_id' => ['required', 'integer', 'exists:chart_of_accounts,id'],
            'date_from' => ['nullable', 'date_format:Y-m-d', 'required_with:date_to'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'required_with:date_from', 'after_or_equal:date_from'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $actor = $request->user();
        if (isset($data['branch_id'])) abort_unless($actor->canAccessBranch((int) $data['branch_id']), 403, 'Akses cabang tidak diizinkan.');
        $account = ChartOfAccount::query()->findOrFail($data['account_id']);
        abort_if(!$account->is_active, 422, 'Akun tidak aktif.');
        $base = JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_lines.account_id', $account->id)
            ->where('journal_entries.status', 'posted');
        if (!$actor->isSuperAdmin()) {
            $branchIds = $actor->branchAccess()->select('branches.id');
            $base->where(function ($query) use ($branchIds): void {
                $query->whereNull('journal_entries.branch_id')->orWhereIn('journal_entries.branch_id', $branchIds);
            })->where(function ($query) use ($branchIds): void {
                $query->whereNull('journal_lines.branch_id')->orWhereIn('journal_lines.branch_id', $branchIds);
            });
        }
        if (isset($data['branch_id'])) {
            $base->where(function ($query) use ($data): void {
                $query->where('journal_entries.branch_id', $data['branch_id'])->orWhere('journal_lines.branch_id', $data['branch_id']);
            });
        }
        $opening = clone $base;
        if (isset($data['date_from'])) $opening->whereDate('journal_entries.journal_date', '<', $data['date_from']);
        else $opening->whereRaw('1 = 0');
        $openingTotals = $opening->selectRaw('COALESCE(SUM(journal_lines.base_debit), 0) AS debit, COALESCE(SUM(journal_lines.base_credit), 0) AS credit')->first();
        $filtered = fn () => (clone $base)
            ->when(isset($data['date_from']), fn ($query) => $query->whereDate('journal_entries.journal_date', '>=', $data['date_from']))
            ->when(isset($data['date_to']), fn ($query) => $query->whereDate('journal_entries.journal_date', '<=', $data['date_to']));
        $entries = $filtered()
            ->select(['journal_lines.id', 'journal_lines.journal_entry_id', 'journal_lines.line_no', 'journal_lines.branch_id',
                'journal_lines.description as line_description', 'journal_lines.base_debit', 'journal_lines.base_credit',
                'journal_entries.journal_no', 'journal_entries.journal_date', 'journal_entries.description as journal_description'])
            ->orderBy('journal_entries.journal_date')->orderBy('journal_entries.id')->orderBy('journal_lines.line_no')
            ->paginate(min(max((int) ($data['per_page'] ?? 25), 1), 100));
        $totals = $filtered()->selectRaw('COALESCE(SUM(journal_lines.base_debit), 0) AS debit, COALESCE(SUM(journal_lines.base_credit), 0) AS credit')->first();
        return response()->json([
            'success' => true,
            'data' => [
                'account' => $account,
                'opening' => ['debit' => (string) $openingTotals->debit, 'credit' => (string) $openingTotals->credit],
                'period_totals' => ['debit' => (string) $totals->debit, 'credit' => (string) $totals->credit],
                'net_movement' => bcsub((string) $totals->debit, (string) $totals->credit, 4),
                'entries' => $entries->items(),
            ],
            'meta' => ['pagination' => ['current_page' => $entries->currentPage(), 'per_page' => $entries->perPage(),
                'last_page' => $entries->lastPage(), 'total' => $entries->total()], 'timestamp' => now()->toISOString()],
        ]);
    }
}
