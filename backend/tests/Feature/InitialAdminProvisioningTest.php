<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InitialAdminProvisioningTest extends TestCase
{
    use RefreshDatabase;

    public function test_initial_admin_command_refuses_to_run_when_a_user_already_exists(): void
    {
        User::create([
            'name' => 'Existing User',
            'email' => 'existing@example.test',
            'password' => 'StrongPassword!123',
        ]);

        $this->artisan('erp:admin:create')
            ->expectsOutput('Administrator awal hanya dapat dibuat ketika belum ada pengguna.')
            ->assertExitCode(1);

        $this->assertDatabaseCount('users', 1);
    }
}
