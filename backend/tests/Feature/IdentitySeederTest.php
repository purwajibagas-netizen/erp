<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class IdentitySeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_creates_permission_catalog_without_demo_users(): void
    {
        Artisan::call('db:seed');

        $this->assertDatabaseHas('permissions', [
            'code' => 'organization.branches.manage',
            'module' => 'organization',
        ]);
        $this->assertDatabaseHas('permissions', [
            'code' => 'identity.roles.manage',
            'module' => 'identity',
        ]);
        $this->assertDatabaseCount('users', 0);
    }
}
