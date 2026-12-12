<?php

namespace App\\Http\\Controllers\\Api\\V1;

use App\\Http\\Controllers\\Controller;
use App\\Models\\ChartOfAccount;
use Illuminate\\Database\\Query\\JoinClause;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Gate;

class TrialBalanceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('accounting.trial-balance.view');
        $data = $request->validate([
            'as_of' => ['required', 'date_format:Y-m-d'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'include_inactive' => ['sometimes', 'boolean'],
        ]);
        $actor = $request->user();
        if (isset($data['branch_id'])) {
            abort_unless($actor->canAccessBranch((int) $data['branch_id']), 403, 'Akses cabang tidak diizinkan.');
        }

        $postedLines = DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_entries.status', 'posted')
            ->whereDate('journal_entries.journal_date', '<=', $data['as_of']);
        if (!$actor->isSuperAdmin()) {
            $branchIds = $actor->branchAccess()->select('branches.id');
            $postedLines->where(function ($query) use ($branchIds): void {
                $query->whereNull('journal_entries.branch_id')->orWhereIn('journal_entries.branch_id', $branchIds);
            })->where(function ($query) use ($branchIds): void {
                $query->whereNull('journal_lines.branch_id')->orWhereIn('journal_lines.branch_id', $branchIds);
            });
        }
        if (isset($data['branch_id'])) {
            $postedLines->where(function ($query) use ($data): void {
                $query->where('journal_entries.branch_id', $data['branch_id'])
                    ->orWhere('journal_lines.branch_id', $data['branch_id']);
            });
        }

        $totals = $postedLines->selectRaw(
            'journal_lines.account_id, SUM(journal_lines.base_debit) AS debit, SUM(journal_lines.base_credit) AS credit'
        )->groupBy('journal_lines.account_id');

        $accounts = ChartOfAccount::query()
            ->leftJoinSub($totals, 'posted_totals', function (JoinClause $join): void {
                $join->on('posted_totals.account_id', '=', 'chart_of_accounts.id');
            })
            ->when(!($data['include_inactive'] ?? false), fn ($query) => $query->where('chart_of_accounts.is_active', true))
            ->orderBy('chart_of_accounts.account_code')
            ->addSelect(DB::raw('COALESCE(posted_totals.debit, 0) AS debit'))
            ->addSelect(DB::raw('COALESCE(posted_totals.credit, 0) AS credit'))
            ->get([
                'chart_of_accounts.id', 'chart_of_accounts.account_code', 'chart_of_accounts.account_name',
                'chart_of_accounts.account_type', 'chart_of_accounts.normal_balance',
            ])
            ->map(function (ChartOfAccount $account): array {
                $debit = (string) ($account->getAttribute('debit') ?? '0.0000');
                $credit = (string) ($account->getAttribute('credit') ?? '0.0000');
                return [
                    'account_id' => $account->id,
                    'account_code' => $account->account_code,
                    'account_name' => $account->account_name,
                    'account_type' => $account->account_type,
                    'normal_balance' => $account->normal_balance,
                    'debit' => $debit,
                    'credit' => $credit,
                    'net_debit' => bcsub($debit, $credit, 4),
                ];
            });

        $totalDebit = '0.0000';
        $totalCredit = '0.0000';
        foreach ($accounts as $row) {
            $totalDebit = bcadd($totalDebit, $row['debit'], 4);
            $totalCredit = bcadd($totalCredit, $row['credit'], 4);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'as_of' => $data['as_of'],
                'branch_id' => $data['branch_id'] ?? null,
                'accounts' => $accounts,
                'totals' => [
                    'debit' => $totalDebit,
                    'credit' => $totalCredit,
                    'difference' => bcsub($totalDebit, $totalCredit, 4),
                ],
            ],
            'meta' => ['timestamp' => now()->toISOString()],
        ]);
    }
}
