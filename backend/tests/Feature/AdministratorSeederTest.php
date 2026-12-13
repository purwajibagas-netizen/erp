<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\AdministratorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdministratorSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrator_seeder_creates_active_full_access_user(): void
    {
        Artisan::call('db:seed', ['--class' => AdministratorSeeder::class]);

        $user = User::query()->where('email', 'admin@example.test')->firstOrFail();

        $this->assertTrue($user->is_active);
        $this->assertTrue($user->isSuperAdmin());
        $this->assertTrue(Hash::check('ChangeMe1234!', $user->password));
        $this->assertTrue($user->hasPermission('organization.document-sequences.manage'));
        $this->assertTrue($user->hasPermission('sales.orders.manage'));

        $role = Role::query()->where('code', 'SUPER_ADMIN')->firstOrFail();
        $this->assertTrue($role->is_super_admin);
        $this->assertSame(
            Permission::query()->count(),
            $role->permissions()->count(),
            'Super administrator role must carry the full permission catalog.'
        );
    }

    public function test_administrator_seeder_is_idempotent(): void
    {
        Artisan::call('db:seed', ['--class' => AdministratorSeeder::class]);
        Artisan::call('db:seed', ['--class' => AdministratorSeeder::class]);

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('roles', 1);
        $this->assertDatabaseHas('users', ['email' => 'admin@example.test', 'is_active' => true]);
    }

    public function test_default_database_seeder_still_creates_no_users(): void
    {
        Artisan::call('db:seed');

        $this->assertDatabaseCount('users', 0);
    }
}
