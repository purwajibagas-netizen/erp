<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Creates the full-access administrator used for local review.
 *
 * Run explicitly (never part of the default db:seed, which intentionally
 * seeds no users):
 *
 *   php artisan db:seed --class=AdministratorSeeder
 *
 * Credentials can be overridden with SEED_ADMIN_EMAIL / SEED_ADMIN_PASSWORD.
 */
class AdministratorSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(IdentityPermissionSeeder::class);

        $role = Role::query()->updateOrCreate(
            ['code' => 'SUPER_ADMIN'],
            [
                'name' => 'Super Administrator',
                'description' => 'Akses penuh ke seluruh modul dan fungsi ERP.',
                'is_system' => true,
                'is_super_admin' => true,
            ]
        );

        // Full permission catalog so the role reads as complete in the role
        // management UI even though is_super_admin already bypasses checks.
        $role->permissions()->sync(Permission::query()->pluck('id')->all());

        $email = env('SEED_ADMIN_EMAIL', 'admin@example.test');
        $password = env('SEED_ADMIN_PASSWORD', 'ChangeMe1234!');

        // firstOrCreate keeps an existing account (and a password the user
        // may already have changed) intact on re-runs.
        $user = User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => 'Administrator',
                'password' => $password,
                'is_active' => true,
            ]
        );

        $user->roles()->syncWithoutDetaching([$role->id]);

        $this->command?->info("Administrator ready: {$email}");
        $this->command?->info("Password: {$password}");
        $this->command?->warn('Override with SEED_ADMIN_EMAIL / SEED_ADMIN_PASSWORD before running in a shared environment.');
    }
}
