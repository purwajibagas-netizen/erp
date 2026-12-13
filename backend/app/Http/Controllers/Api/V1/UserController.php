<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function scopes(): JsonResponse
    {
        Gate::authorize('identity.users.manage');
        return $this->success([
            'branches' => Branch::query()->visibleTo(request()->user())->orderBy('code')->get(['id', 'code', 'name']),
            'warehouses' => Warehouse::query()->visibleTo(request()->user())->with('branch:id,code,name')->orderBy('branch_id')->orderBy('code')->get(['id', 'branch_id', 'code', 'name']),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('identity.users.view');

        $users = User::query()->with(['roles:id,code,name', 'branchAccess:id,code,name', 'warehouseAccess:id,branch_id,code,name'])
            ->orderBy('name')->paginate(min(max($request->integer('per_page', 25), 1), 100));

        return $this->success($users->items(), [
            'current_page' => $users->currentPage(),
            'per_page' => $users->perPage(),
            'last_page' => $users->lastPage(),
            'total' => $users->total(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('identity.users.manage');
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email:rfc', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'role_ids' => ['sometimes', 'array'],
            'role_ids.*' => ['integer', 'distinct', 'exists:roles,id'],
            'branch_ids' => ['sometimes', 'array'],
            'branch_ids.*' => ['integer', 'distinct', 'exists:branches,id'],
            'warehouse_ids' => ['sometimes', 'array'],
            'warehouse_ids.*' => ['integer', 'distinct', 'exists:warehouses,id'],
        ]);

        $this->guardRoleAssignment($request->user(), $validated['role_ids'] ?? []);
        $this->validateWarehouseBranches($validated['branch_ids'] ?? [], $validated['warehouse_ids'] ?? []);

        $user = DB::transaction(function () use ($validated, $request): User {
            $user = User::query()->create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
                'is_active' => $validated['is_active'] ?? true,
            ]);
            $this->syncAssignments($user, $validated, $request->user()->id);
            return $user;
        });

        return $this->success(['user' => $this->present($user->fresh())], 201);
    }

    public function show(User $user): JsonResponse
    {
        Gate::authorize('identity.users.view');
        return $this->success(['user' => $this->present($user)]);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        Gate::authorize('identity.users.manage');
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['sometimes', 'required', 'string', 'min:12', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'role_ids' => ['sometimes', 'array'],
            'role_ids.*' => ['integer', 'distinct', 'exists:roles,id'],
            'branch_ids' => ['sometimes', 'array'],
            'branch_ids.*' => ['integer', 'distinct', 'exists:branches,id'],
            'warehouse_ids' => ['sometimes', 'array'],
            'warehouse_ids.*' => ['integer', 'distinct', 'exists:warehouses,id'],
        ]);

        if ($user->is($request->user()) && array_key_exists('is_active', $validated) && ! $validated['is_active']) {
            throw ValidationException::withMessages(['is_active' => 'Anda tidak dapat menonaktifkan akun sendiri.']);
        }

        if (array_key_exists('role_ids', $validated)) {
            $this->guardRoleAssignment($request->user(), $validated['role_ids']);
        }
        $branches = $validated['branch_ids'] ?? $user->branchAccess()->pluck('branches.id')->all();
        $warehouses = $validated['warehouse_ids'] ?? $user->warehouseAccess()->pluck('warehouses.id')->all();
        if (array_key_exists('branch_ids', $validated) || array_key_exists('warehouse_ids', $validated)) {
            $this->validateWarehouseBranches($branches, $warehouses);
        }

        DB::transaction(function () use ($user, $validated, $request): void {
            $superRoles = Role::query()->where('is_super_admin', true)->lockForUpdate()->get();
            $targetIsSuperAdmin = $user->roles()->where('is_super_admin', true)->exists();
            $keepsSuperAdmin = ! array_key_exists('role_ids', $validated)
                || Role::query()->whereIn('id', $validated['role_ids'])->where('is_super_admin', true)->exists();
            $deactivates = array_key_exists('is_active', $validated) && ! $validated['is_active'];

            if ($targetIsSuperAdmin && (! $keepsSuperAdmin || $deactivates)) {
                $activeSuperAdmins = User::query()->where('is_active', true)
                    ->whereHas('roles', fn ($query) => $query->whereIn('roles.id', $superRoles->modelKeys()))
                    ->count();
                if ($activeSuperAdmins <= 1) {
                    throw ValidationException::withMessages([
                        'role_ids' => 'Super administrator aktif terakhir tidak dapat diturunkan atau dinonaktifkan.',
                    ]);
                }
            }

            $user->update(collect($validated)->only(['name', 'email', 'password', 'is_active'])->all());
            $this->syncAssignments($user, $validated, $request->user()->id);
        });

        return $this->success(['user' => $this->present($user->fresh())]);
    }

    private function guardRoleAssignment(User $actor, array $roleIds): void
    {
        if ($actor->isSuperAdmin()) {
            return;
        }

        $roles = Role::query()->with('permissions')->whereIn('id', $roleIds)->get();
        abort_if($roles->contains(fn (Role $role) => $role->is_super_admin), 403,
            'Hanya super administrator yang dapat memberikan role super administrator.');

        $actorPermissions = $actor->roles()->with('permissions')->get()
            ->flatMap(fn (Role $role) => $role->permissions->pluck('code'))->unique();
        $delegatedPermissions = $roles->flatMap(
            fn (Role $role) => $role->permissions->pluck('code')
        )->unique();

        abort_if($delegatedPermissions->diff($actorPermissions)->isNotEmpty(), 403,
            'Anda tidak dapat memberikan permission yang tidak dimiliki sendiri.');
    }

    private function validateWarehouseBranches(array $branchIds, array $warehouseIds): void
    {
        if ($warehouseIds === []) {
            return;
        }

        $validCount = Warehouse::query()->whereIn('id', $warehouseIds)
            ->whereIn('branch_id', $branchIds)->count();
        if ($validCount !== count($warehouseIds)) {
            throw ValidationException::withMessages([
                'warehouse_ids' => 'Setiap gudang yang ditetapkan harus berada pada salah satu cabang yang ditetapkan.',
            ]);
        }
    }

    private function syncAssignments(User $user, array $validated, int $actorId): void
    {
        if (array_key_exists('role_ids', $validated)) {
            $sync = [];
            foreach ($validated['role_ids'] as $roleId) {
                $sync[$roleId] = ['assigned_by' => $actorId, 'assigned_at' => now()];
            }
            $user->roles()->sync($sync);
        }
        if (array_key_exists('branch_ids', $validated)) {
            $sync = [];
            foreach ($validated['branch_ids'] as $branchId) {
                $sync[$branchId] = ['assigned_at' => now(), 'is_default' => false];
            }
            $user->branchAccess()->sync($sync);
        }
        if (array_key_exists('warehouse_ids', $validated)) {
            $sync = [];
            foreach ($validated['warehouse_ids'] as $warehouseId) {
                $sync[$warehouseId] = ['assigned_at' => now()];
            }
            $user->warehouseAccess()->sync($sync);
        }
    }

    private function present(User $user): array
    {
        $user->load(['roles:id,code,name', 'branchAccess:id,code,name', 'warehouseAccess:id,branch_id,code,name']);
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'is_active' => $user->is_active,
            'roles' => $user->roles,
            'branches' => $user->branchAccess,
            'warehouses' => $user->warehouseAccess,
            'created_at' => $user->created_at,
        ];
    }

    private function success(array $data, array|int $pagination = [], int $status = 200): JsonResponse
    {
        if (is_int($pagination)) { $status = $pagination; $pagination = []; }
        return response()->json([
            'success' => true,
            'data' => $data,
            'meta' => array_filter(['pagination' => $pagination ?: null, 'timestamp' => now()->toISOString()]),
        ], $status);
    }
}
