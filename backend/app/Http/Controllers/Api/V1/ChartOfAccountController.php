<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ChartOfAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ChartOfAccountController extends Controller
{
    private const ACCOUNT_TYPES = ['ASSET', 'LIABILITY', 'EQUITY', 'REVENUE', 'EXPENSE'];

    private const NORMAL_BALANCES = ['DEBIT', 'CREDIT'];

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('accounting.coa.view');

        $query = ChartOfAccount::query()
            ->with(['parent:id,account_code,account_name'])
            ->withCount('children')
            ->orderBy('account_code');

        if ($request->filled('search')) {
            $search = trim((string) $request->query('search'));
            $query->where(function ($builder) use ($search): void {
                $builder->where('account_code', 'like', "%{$search}%")
                    ->orWhere('account_name', 'like', "%{$search}%");
            });
        }

        if ($request->filled('account_type')) {
            $query->where('account_type', $request->query('account_type'));
        }

        if ($request->has('is_active')) {
            $query->where('is_active', filter_var($request->query('is_active'), FILTER_VALIDATE_BOOLEAN));
        }

        if ($request->has('parent_id')) {
            $query->where('parent_id', $request->query('parent_id'));
        }

        $accounts = $query->paginate(min(max((int) $request->query('per_page', 50), 1), 100));

        return $this->success($accounts->items(), [
            'current_page' => $accounts->currentPage(),
            'per_page' => $accounts->perPage(),
            'last_page' => $accounts->lastPage(),
            'total' => $accounts->total(),
        ]);
    }

    public function show(ChartOfAccount $chartOfAccount): JsonResponse
    {
        Gate::authorize('accounting.coa.view');

        return $this->success($chartOfAccount->load([
            'parent:id,account_code,account_name',
            'children:id,account_code,account_name,parent_id,account_type,normal_balance,cash_bank_type,is_active',
        ]));
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('accounting.coa.manage');

        $data = $request->validate([
            'account_code' => ['required', 'string', 'max:64', 'unique:chart_of_accounts,account_code'],
            'account_name' => ['required', 'string', 'max:200'],
            'parent_id' => ['nullable', 'integer', 'exists:chart_of_accounts,id'],
            'account_type' => ['required', Rule::in(self::ACCOUNT_TYPES)],
            'normal_balance' => ['required', Rule::in(self::NORMAL_BALANCES)],
            'cash_bank_type' => ['nullable', Rule::in(['CASH', 'BANK'])],
            'is_control_account' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (($data['cash_bank_type'] ?? null) !== null && (($data['account_type'] ?? null) !== 'ASSET' || ($data['normal_balance'] ?? null) !== 'DEBIT')) {
            throw ValidationException::withMessages(['cash_bank_type' => 'Klasifikasi kas/bank hanya berlaku untuk akun ASSET dengan saldo normal DEBIT.']);
        }

        $account = DB::transaction(function () use ($data): ChartOfAccount {
            if (($data['parent_id'] ?? null) !== null) {
                $this->lockHierarchy();
            }

            return ChartOfAccount::query()->create($data);
        });

        return $this->success($account->load('parent:id,account_code,account_name'), status: 201);
    }

    public function update(Request $request, ChartOfAccount $chartOfAccount): JsonResponse
    {
        Gate::authorize('accounting.coa.manage');

        $data = $request->validate([
            'account_code' => ['sometimes', 'required', 'string', 'max:64', Rule::unique('chart_of_accounts', 'account_code')->ignore($chartOfAccount->id)],
            'account_name' => ['sometimes', 'required', 'string', 'max:200'],
            'parent_id' => ['sometimes', 'nullable', 'integer', 'exists:chart_of_accounts,id'],
            'account_type' => ['sometimes', 'required', Rule::in(self::ACCOUNT_TYPES)],
            'normal_balance' => ['sometimes', 'required', Rule::in(self::NORMAL_BALANCES)],
            'cash_bank_type' => ['sometimes', 'nullable', Rule::in(['CASH', 'BANK'])],
            'is_control_account' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $effectiveType = $data['account_type'] ?? $chartOfAccount->account_type;
        $effectiveBalance = $data['normal_balance'] ?? $chartOfAccount->normal_balance;
        $effectiveCashBankType = array_key_exists('cash_bank_type', $data) ? $data['cash_bank_type'] : $chartOfAccount->cash_bank_type;
        if ($effectiveCashBankType !== null && ($effectiveType !== 'ASSET' || $effectiveBalance !== 'DEBIT')) {
            throw ValidationException::withMessages(['cash_bank_type' => 'Klasifikasi kas/bank hanya berlaku untuk akun ASSET dengan saldo normal DEBIT.']);
        }

        $account = DB::transaction(function () use ($data, $chartOfAccount): ChartOfAccount {
            if (array_key_exists('parent_id', $data)) {
                $this->lockHierarchy();

                if ($data['parent_id'] !== null) {
                    abort_if((int) $data['parent_id'] === (int) $chartOfAccount->id, 422, 'Akun tidak dapat menjadi induk bagi dirinya sendiri.');

                    $descendantIds = $this->descendantIds($chartOfAccount);
                    abort_if(in_array((int) $data['parent_id'], $descendantIds, true), 422, 'Hierarki akun tidak boleh membentuk siklus.');
                }
            }

            $chartOfAccount->update($data);

            return $chartOfAccount->refresh();
        });

        return $this->success($account->load('parent:id,account_code,account_name'));
    }

    /**
     * Serialize every API operation that can add or move a parent-child edge.
     * The singleton row must be locked before reading the hierarchy.
     */
    private function lockHierarchy(): void
    {
        $lock = DB::table('chart_of_account_hierarchy_locks')
            ->where('id', 1)
            ->lockForUpdate()
            ->first();

        if ($lock === null) {
            throw new \RuntimeException('Chart of account hierarchy mutex is missing.');
        }
    }

    private function descendantIds(ChartOfAccount $account): array
    {
        $ids = [];
        $pending = [$account->id];

        while ($pending !== []) {
            $parentId = array_pop($pending);
            $children = ChartOfAccount::query()->where('parent_id', $parentId)->pluck('id')->all();

            foreach ($children as $childId) {
                $childId = (int) $childId;
                if (! in_array($childId, $ids, true)) {
                    $ids[] = $childId;
                    $pending[] = $childId;
                }
            }
        }

        return $ids;
    }

    private function success(mixed $data, array $pagination = [], int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $data,
            'meta' => array_filter([
                'pagination' => $pagination ?: null,
                'timestamp' => now()->toISOString(),
            ]),
        ], $status);
    }
}
