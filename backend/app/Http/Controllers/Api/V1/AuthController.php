<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email:rfc', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'remember' => ['sometimes', 'boolean'],
        ]);

        if (! Auth::guard('web')->attempt(
            ['email' => $credentials['email'], 'password' => $credentials['password'], 'is_active' => true],
            $credentials['remember'] ?? false
        )) {
            throw ValidationException::withMessages([
                'email' => ['Email atau kata sandi tidak valid.'],
            ]);
        }

        $request->session()->regenerate();

        return response()->json([
            'success' => true,
            'data' => ['user' => $this->userPayload($request)],
            'meta' => ['timestamp' => now()->toISOString()],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => ['user' => $this->userPayload($request)],
            'meta' => ['timestamp' => now()->toISOString()],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json([
            'success' => true,
            'data' => ['message' => 'Berhasil keluar.'],
            'meta' => ['timestamp' => now()->toISOString()],
        ]);
    }

    private function userPayload(Request $request): array
    {
        $user = $request->user()->loadMissing('roles.permissions', 'branchAccess', 'warehouseAccess');

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'roles' => $user->roles->pluck('code')->values(),
            'permissions' => $user->roles->flatMap(
                fn ($role) => $role->permissions->pluck('code')
            )->unique()->values(),
            'branch_ids' => $user->branchAccess->modelKeys(),
            'default_branch_id' => $user->branchAccess->firstWhere('pivot.is_default', true)?->id,
            'warehouse_ids' => $user->warehouseAccess->modelKeys(),
            'is_super_admin' => $user->isSuperAdmin(),
        ];
    }
}
