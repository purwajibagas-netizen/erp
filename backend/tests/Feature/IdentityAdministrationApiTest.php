<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IdentityAdministrationApiTest extends TestCase
{
    use RefreshDatabase;

    private function actor(bool $superAdmin = false): User
    {
        $user = User::create([
            'name' => 'Identity Admin',
            'email' => fake()->unique()->safeEmail(),
            'password' => 'StrongPassword!123',
        ]);
        $role = Role::create([
            'code' => $superAdmin ? 'SUPER_ADMIN' : 'IDENTITY_ADMIN',
            'name' => $superAdmin ? 'Super Administrator' : 'Identity Administrator',
            'is_system' => $superAdmin,
            'is_super_admin' => $superAdmin,
        ]);
        if (! $superAdmin) {
            $permissions = collect(['identity.users.view', 'identity.users.manage', 'identity.roles.view', 'identity.roles.manage', 'organization.branches.view'])
                ->map(fn (string $code) => Permission::create([
                    'code' => $code,
                    'name' => $code,
                    'module' => 'identity',
                ]));
            $role->permissions()->attach($permissions->pluck('id')->all());
        }
        $user->roles()->attach($role, ['assigned_at' => now()]);
        return $user;
    }


    public function test_identity_scope_reference_data_is_limited_to_actor_branch_access(): void
    {
        $actor = $this->actor();
        $allowedBranch = Branch::create(['code' => 'JKT', 'name' => 'Jakarta']);
        $hiddenBranch = Branch::create(['code' => 'SBY', 'name' => 'Surabaya']);
        $allowedWarehouse = Warehouse::create([
            'branch_id' => $allowedBranch->id,
            'code' => 'MAIN',
            'name' => 'Main Jakarta',
        ]);
        $hiddenWarehouse = Warehouse::create([
            'branch_id' => $hiddenBranch->id,
            'code' => 'MAIN',
            'name' => 'Main Surabaya',
        ]);
        $actor->branchAccess()->attach($allowedBranch);

        $this->actingAs($actor, 'web')->getJson('/api/v1/identity/scopes')
            ->assertOk()
            ->assertJsonFragment(['id' => $allowedBranch->id, 'code' => 'JKT', 'name' => 'Jakarta'])
            ->assertJsonFragment(['id' => $allowedWarehouse->id, 'branch_id' => $allowedBranch->id, 'code' => 'MAIN', 'name' => 'Main Jakarta'])
            ->assertJsonMissing(['id' => $hiddenBranch->id, 'code' => 'SBY', 'name' => 'Surabaya'])
            ->assertJsonMissing(['id' => $hiddenWarehouse->id, 'branch_id' => $hiddenBranch->id, 'code' => 'MAIN', 'name' => 'Main Surabaya']);
    }

    public function test_identity_admin_can_create_user_with_roles_and_scopes(): void
    {
        $actor = $this->actor();
        $role = Role::create(['code' => 'FINANCE', 'name' => 'Finance']);
        $branch = Branch::create(['code' => 'JKT', 'name' => 'Jakarta']);
        $warehouse = Warehouse::create(['branch_id' => $branch->id, 'code' => 'MAIN', 'name' => 'Main']);

        $this->actingAs($actor, 'web')->postJson('/api/v1/identity/users', [
            'name' => 'Finance User',
            'email' => 'finance@example.test',
            'password' => 'A-Strong-Password-123',
            'role_ids' => [$role->id],
            'branch_ids' => [$branch->id],
            'warehouse_ids' => [$warehouse->id],
        ])->assertCreated()
            ->assertJsonPath('data.user.email', 'finance@example.test')
            ->assertJsonPath('data.user.roles.0.id', $role->id)
            ->assertJsonPath('data.user.branches.0.id', $branch->id)
            ->assertJsonPath('data.user.warehouses.0.id', $warehouse->id);

        $this->assertDatabaseHas('users', ['email' => 'finance@example.test', 'is_active' => true]);
    }

    public function test_identity_admin_cannot_assign_super_admin_role(): void
    {
        $actor = $this->actor();
        $superRole = Role::create([
            'code' => 'SUPER_ADMIN',
            'name' => 'Super Administrator',
            'is_system' => true,
            'is_super_admin' => true,
        ]);

        $this->actingAs($actor, 'web')->postJson('/api/v1/identity/users', [
            'name' => 'Escalation',
            'email' => 'escalation@example.test',
            'password' => 'A-Strong-Password-123',
            'role_ids' => [$superRole->id],
        ])->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'escalation@example.test']);
    }

    public function test_identity_admin_cannot_delegate_permissions_they_do_not_hold(): void
    {
        $actor = $this->actor();
        $elevated = Role::create(['code' => 'ORG_ADMIN', 'name' => 'Organization Admin']);
        $branchPermission = Permission::create([
            'code' => 'organization.branches.manage',
            'name' => 'Manage branches',
            'module' => 'organization',
        ]);
        $elevated->permissions()->attach($branchPermission);

        $this->actingAs($actor, 'web')->postJson('/api/v1/identity/users', [
            'name' => 'Escalated User',
            'email' => 'escalated@example.test',
            'password' => 'A-Strong-Password-123',
            'role_ids' => [$elevated->id],
        ])->assertForbidden();

        $this->postJson('/api/v1/identity/roles', [
            'code' => 'grant-branch-admin',
            'name' => 'Grant Branch Admin',
            'permission_ids' => [$branchPermission->id],
        ])->assertForbidden();
    }

    public function test_identity_admin_can_create_custom_role_but_cannot_edit_system_role(): void
    {
        $actor = $this->actor();
        $permission = Permission::firstOrCreate(
            ['code' => 'organization.branches.view'],
            ['name' => 'View branches', 'module' => 'organization']
        );
        $systemRole = Role::create([
            'code' => 'SYSTEM_ROLE',
            'name' => 'System Role',
            'is_system' => true,
        ]);

        $this->actingAs($actor, 'web')->postJson('/api/v1/identity/roles', [
            'code' => 'branch-reader',
            'name' => 'Branch Reader',
            'permission_ids' => [$permission->id],
        ])->assertCreated()->assertJsonPath('data.role.code', 'BRANCH-READER');

        $this->patchJson("/api/v1/identity/roles/{$systemRole->id}", [
            'name' => 'Tampered System Role',
        ])->assertForbidden();
    }

    public function test_identity_user_must_assign_warehouse_within_assigned_branch(): void
    {
        $actor = $this->actor();
        $branchA = Branch::create(['code' => 'JKT', 'name' => 'Jakarta']);
        $branchB = Branch::create(['code' => 'SBY', 'name' => 'Surabaya']);
        $warehouse = Warehouse::create(['branch_id' => $branchB->id, 'code' => 'MAIN', 'name' => 'Main']);

        $this->actingAs($actor, 'web')->postJson('/api/v1/identity/users', [
            'name' => 'Invalid Scope',
            'email' => 'invalid-scope@example.test',
            'password' => 'A-Strong-Password-123',
            'branch_ids' => [$branchA->id],
            'warehouse_ids' => [$warehouse->id],
        ])->assertUnprocessable()->assertJsonValidationErrors('warehouse_ids');
    }

    public function test_last_active_super_admin_cannot_be_demoted(): void
    {
        $superAdmin = $this->actor(true);

        $this->actingAs($superAdmin, 'web')->patchJson("/api/v1/identity/users/{$superAdmin->id}", [
            'role_ids' => [],
        ])->assertUnprocessable()->assertJsonValidationErrors('role_ids');

        $this->assertDatabaseHas('role_user', [
            'user_id' => $superAdmin->id,
            'role_id' => $superAdmin->roles()->firstOrFail()->id,
        ]);
    }

    public function test_branch_scoped_manager_cannot_create_a_new_company_branch(): void
    {
        $user = User::create([
            'name' => 'Branch Manager',
            'email' => 'branch-manager@example.test',
            'password' => 'StrongPassword!123',
        ]);
        $role = Role::create(['code' => 'BRANCH_MANAGER', 'name' => 'Branch Manager']);
        $permission = Permission::create([
            'code' => 'organization.branches.manage',
            'name' => 'Manage branches',
            'module' => 'organization',
        ]);
        $role->permissions()->attach($permission);
        $user->roles()->attach($role, ['assigned_at' => now()]);

        $this->actingAs($user, 'web')->postJson('/api/v1/organization/branches', [
            'code' => 'NEW',
            'name' => 'New Branch',
        ])->assertForbidden();

        $this->assertDatabaseMissing('branches', ['code' => 'NEW']);
    }
}
