<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class BranchController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('organization.branches.view');

        $branches = Branch::query()
            ->visibleTo($request->user())
            ->orderBy('code')
            ->paginate(25);

        return response()->json([
            'success' => true,
            'data' => $branches->items(),
            'meta' => [
                'pagination' => [
                    'current_page' => $branches->currentPage(),
                    'per_page' => $branches->perPage(),
                    'last_page' => $branches->lastPage(),
                    'total' => $branches->total(),
                ],
                'timestamp' => now()->toISOString(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('organization.branches.manage');
        abort_unless($request->user()->isSuperAdmin(), 403, 'Hanya super administrator yang dapat membuat cabang baru.');

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:32', 'alpha_dash', 'unique:branches,code'],
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:5000'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email:rfc', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $branch = Branch::query()->create($validated);

        return $this->success(['branch' => $branch], 201);
    }

    public function show(Request $request, Branch $branch): JsonResponse
    {
        Gate::authorize('organization.branches.view');
        abort_unless($request->user()->canAccessBranch($branch->id), 403);

        return $this->success(['branch' => $branch->load('warehouses')]);
    }

    public function update(Request $request, Branch $branch): JsonResponse
    {
        Gate::authorize('organization.branches.manage');
        abort_unless($request->user()->canAccessBranch($branch->id), 403);

        $validated = $request->validate([
            'code' => ['sometimes', 'required', 'string', 'max:32', 'alpha_dash', Rule::unique('branches', 'code')->ignore($branch->id)],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'address' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'email' => ['sometimes', 'nullable', 'email:rfc', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $branch->update($validated);

        return $this->success(['branch' => $branch->refresh()]);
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
