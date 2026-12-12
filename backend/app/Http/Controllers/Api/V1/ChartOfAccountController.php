<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ChartOfAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ChartOfAccountController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('accounting.coa.view');

        $filters = request()->validate(['search' => ['sometimes', 'string', 'max:100']]);
        $search = trim((string) ($filters['search'] ?? ''));

        $rows = ChartOfAccount::query()
            ->with('parent:id,account_code,account_name')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($matches) use ($search): void {
                    $matches->where('account_code', 'like', '%'.$search.'%')
                        ->orWhere('account_name', 'like', '%'.$search.'%');
                });
            })
            ->orderBy('account_code')
            ->paginate(min(max((int) request('per_page', 50), 1), 100));

        return $this->success($rows->items(), [
            'current_page' => $rows->currentPage(),
            'per_page' => $rows->perPage(),
            'last_page' => $rows->lastPage(),
            'total' => $rows->total(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('accounting.coa.manage');

        $data = $request->validate([
            'account_code' => ['required', 'string', 'max:64', 'unique:chart_of_accounts,account_code'],
            'account_name' => ['required', 'string', 'max:180'],
            'parent_id' => ['nullable', 'integer', 'exists:chart_of_accounts,id'],
            'account_type' => ['required', 'string', 'max:40'],
            'normal_balance' => ['required', 'string', 'max:20'],
            'is_control_account' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        abort_if(isset($data['parent_id']) && (int) $data['parent_id'] === 0, 422);

        return $this->success(ChartOfAccount::query()->create($data), status: 201);
    }

    public function update(Request $request, ChartOfAccount $chartOfAccount): JsonResponse
    {
        Gate::authorize('accounting.coa.manage');

        $data = $request->validate([
            'account_code' => ['sometimes', 'required', 'string', 'max:64', Rule::unique('chart_of_accounts', 'account_code')->ignore($chartOfAccount->id)],
            'account_name' => ['sometimes', 'required', 'string', 'max:180'],
            'parent_id' => ['sometimes', 'nullable', 'integer', 'exists:chart_of_accounts,id'],
            'account_type' => ['sometimes', 'required', 'string', 'max:40'],
            'normal_balance' => ['sometimes', 'required', 'string', 'max:20'],
            'is_control_account' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (array_key_exists('parent_id', $data) && $data['parent_id'] !== null) {
            abort_if((int) $data['parent_id'] === $chartOfAccount->id, 422, 'Akun tidak dapat menjadi induk bagi dirinya sendiri.');

            $descendantIds = $this->descendantIds($chartOfAccount);
            abort_if(in_array((int) $data['parent_id'], $descendantIds, true), 422, 'Akun tidak dapat dipindahkan ke dalam turunannya sendiri.');
        }

        $chartOfAccount->update($data);

        return $this->success($chartOfAccount->refresh()->load('parent:id,account_code,account_name'));
    }

    private function descendantIds(ChartOfAccount $account): array
    {
        $ids = [];
        $queue = $account->children()->pluck('id')->all();

        while ($queue !== []) {
            $id = (int) array_shift($queue);
            if (in_array($id, $ids, true)) {
                continue;
            }
            $ids[] = $id;
            $queue = array_merge($queue, ChartOfAccount::query()->where('parent_id', $id)->pluck('id')->all());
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
