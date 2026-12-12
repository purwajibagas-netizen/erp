<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Warehouse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class WarehouseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('organization.warehouses.view');

        $warehouses = Warehouse::query()
            ->visibleTo($request->user())
            ->with('branch:id,code,name')
            ->orderBy('branch_id')
            ->orderBy('code')
            ->paginate(25);

        return response()->json([
            'success' => true,
            'data' => $warehouses->items(),
            'meta' => [
                'pagination' => [
                    'current_page' => $warehouses->currentPage(),
                    'per_page' => $warehouses->perPage(),
                    'last_page' => $warehouses->lastPage(),
                    'total' => $warehouses->total(),
                ],
                'timestamp' => now()->toISOString(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('organization.warehouses.manage');

        $validated = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'code' => [
                'required',
                'string',
                'max:32',
                'alpha_dash',
                Rule::unique('warehouses', 'code')->where('branch_id', $request->integer('branch_id')),
            ],
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        abort_unless($request->user()->canAccessBranch((int) $validated['branch_id']), 403);

        $warehouse = Warehouse::query()->create($validated)->load('branch:id,code,name');

        return $this->success(['warehouse' => $warehouse], 201);
    }

    public function show(Request $request, Warehouse $warehouse): JsonResponse
    {
        Gate::authorize('organization.warehouses.view');
        abort_unless($request->user()->canAccessWarehouse($warehouse->id), 403);

        return $this->success(['warehouse' => $warehouse->load('branch:id,code,name')]);
    }

    public function update(Request $request, Warehouse $warehouse): JsonResponse
    {
        Gate::authorize('organization.warehouses.manage');
        abort_unless($request->user()->canAccessWarehouse($warehouse->id), 403);

        $validated = $request->validate([
            'branch_id' => ['sometimes', 'required', 'integer', 'exists:branches,id'],
            'code' => [
                'sometimes',
                'required',
                'string',
                'max:32',
                'alpha_dash',
                Rule::unique('warehouses', 'code')
                    ->where('branch_id', $request->integer('branch_id', $warehouse->branch_id))
                    ->ignore($warehouse->id),
            ],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'address' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (isset($validated['branch_id'])) {
            abort_unless($request->user()->canAccessBranch((int) $validated['branch_id']), 403);
        }

        $warehouse->update($validated);

        return $this->success(['warehouse' => $warehouse->refresh()->load('branch:id,code,name')]);
    }

    private function success(array $data, int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $data,
            'meta' => ['timestamp' => now()->toISOString()],
        ], $status);
    }
}
