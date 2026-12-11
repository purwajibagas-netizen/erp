<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class RoleController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('identity.roles.view');
        $roles = Role::query()->with('permissions:id,code,name,module')
            ->withCount('users')->orderBy('is_system', 'desc')->orderBy('name')->get();

        return $this->success(['roles' => $roles]);
    }

    public function permissions(): JsonResponse
    {
        Gate::authorize('identity.roles.view');
        return $this->success(['permissions' => Permission::query()->orderBy('module')->orderBy('code')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('identity.roles.manage');
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:64', 'alpha_dash', 'unique:roles,code'],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:5000'],
            'permission_ids' => ['sometimes', 'array'],
            'permission_ids.*' => ['integer', 'distinct', 'exists:permissions,id'],
        ]);

        $this->guardPermissionDelegation($request->user(), $validated['permission_ids'] ?? []);

        $role = DB::transaction(function () use ($validated): Role {
            $role = Role::query()->create([
                'code' => strtoupper($validated['code']),
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'is_system' => false,
                'is_super_admin' => false,
            ]);
            $role->permissions()->sync($validated['permission_ids'] ?? []);
            return $role->load('permissions:id,code,name,module');
        });

        return $this->success(['role' => $role], 201);
    }

    public function update(Request $request, Role $role): JsonResponse
    {
        Gate::authorize('identity.roles.manage');
        abort_if($role->is_system || $role->is_super_admin, 403, 'Role sistem tidak dapat diubah melalui API.');
        $validated = $request->validate([
            'code' => ['sometimes', 'required', 'string', 'max:64', 'alpha_dash', Rule::unique('roles', 'code')->ignore($role->id)],
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'permission_ids' => ['sometimes', 'array'],
            'permission_ids.*' => ['integer', 'distinct', 'exists:permissions,id'],
        ]);

        if (array_key_exists('permission_ids', $validated)) {
            $this->guardPermissionDelegation($request->user(), $validated['permission_ids']);
        }

        DB::transaction(function () use ($role, $validated): void {
            $role->update(collect($validated)->only(['code', 'name', 'description'])->all());
            if (array_key_exists('permission_ids', $validated)) {
                $role->permissions()->sync($validated['permission_ids']);
            }
        });

        return $this->success(['role' => $role->fresh()->load('permissions:id,code,name,module')]);
    }

    private function guardPermissionDelegation(User $actor, array $permissionIds): void
    {
        if ($actor->isSuperAdmin() || $permissionIds === []) {
            return;
        }

        $actorPermissions = $actor->roles()->with('permissions')->get()
            ->flatMap(fn (Role $role) => $role->permissions->pluck('id'))->unique();
        abort_if(collect($permissionIds)->diff($actorPermissions)->isNotEmpty(), 403,
            'Anda tidak dapat memberikan permission yang tidak dimiliki sendiri.');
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
