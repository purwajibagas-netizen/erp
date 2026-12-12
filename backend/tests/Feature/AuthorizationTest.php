<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_permission_and_branch_warehouse_scope_are_enforced_by_user_model(): void
    {
        $user = User::create([
            'name' => 'Branch Operator',
            'email' => 'operator@example.test',
            'password' => 'StrongPassword!123',
        ]);

        $role = Role::create(['code' => 'BRANCH_OPERATOR', 'name' => 'Branch Operator']);
        $permission = Permission::create([
            'code' => 'inventory.view',
            'name' => 'View inventory',
            'module' => 'inventory',
        ]);
        $role->permissions()->attach($permission);
        $user->roles()->attach($role);

        $branch = Branch::create(['code' => 'JKT', 'name' => 'Jakarta']);
        $otherBranch = Branch::create(['code' => 'SBY', 'name' => 'Surabaya']);
        $warehouse = Warehouse::create([
            'branch_id' => $branch->id,
            'code' => 'MAIN',
            'name' => 'Main Warehouse',
        ]);
        $otherWarehouse = Warehouse::create([
            'branch_id' => $otherBranch->id,
            'code' => 'MAIN',
            'name' => 'Main Warehouse',
        ]);
        $user->branchAccess()->attach($branch);

        $this->assertTrue($user->hasPermission('inventory.view'));
        $this->assertFalse($user->hasPermission('inventory.manage'));
        $this->assertTrue($user->canAccessBranch($branch->id));
        $this->assertFalse($user->canAccessBranch($otherBranch->id));
        $this->assertTrue($user->canAccessWarehouse($warehouse->id));
        $this->assertFalse($user->canAccessWarehouse($otherWarehouse->id));
    }

    public function test_super_admin_role_bypasses_permission_and_scope_checks(): void
    {
        $user = User::create([
            'name' => 'System Admin',
            'email' => 'root@example.test',
            'password' => 'StrongPassword!123',
        ]);
        $role = Role::create([
            'code' => 'SUPER_ADMIN',
            'name' => 'Super Administrator',
            'is_system' => true,
            'is_super_admin' => true,
        ]);
        $user->roles()->attach($role);

        $this->assertTrue($user->hasPermission('anything.manage'));
        $this->assertTrue($user->canAccessBranch(999));
        $this->assertTrue($user->canAccessWarehouse(999));
    }
}
