<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_user_can_login_and_read_own_identity(): void
    {
        $user = User::create([
            'name' => 'ERP Administrator',
            'email' => 'admin@example.test',
            'password' => Hash::make('StrongPassword!123'),
        ]);

        $this->withHeader('Origin', 'http://localhost:3000')->postJson('/api/v1/auth/login', [
            'email' => 'admin@example.test',
            'password' => 'StrongPassword!123',
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.email', 'admin@example.test');

        $this->assertAuthenticatedAs($user, 'web');

        $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id);
    }

    public function test_inactive_user_cannot_login(): void
    {
        User::create([
            'name' => 'Disabled User',
            'email' => 'disabled@example.test',
            'password' => Hash::make('StrongPassword!123'),
            'is_active' => false,
        ]);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'disabled@example.test',
            'password' => 'StrongPassword!123',
        ])->assertUnprocessable();
    }


    public function test_login_failure_does_not_disclose_whether_email_exists(): void
    {
        User::create([
            'name' => 'Known Account',
            'email' => 'known@example.test',
            'password' => Hash::make('StrongPassword!123'),
        ]);

        $unknownEmailResponse = $this->postJson('/api/v1/auth/login', [
            'email' => 'unknown@example.test',
            'password' => 'StrongPassword!123',
        ]);

        $wrongPasswordResponse = $this->postJson('/api/v1/auth/login', [
            'email' => 'known@example.test',
            'password' => 'WrongPassword!123',
        ]);

        $unknownEmailResponse->assertUnprocessable();
        $wrongPasswordResponse->assertUnprocessable();

        $this->assertSame(
            $unknownEmailResponse->json('errors.email'),
            $wrongPasswordResponse->json('errors.email')
        );
        $this->assertSame(
            'Email atau kata sandi tidak valid.',
            $unknownEmailResponse->json('errors.email.0')
        );
    }

    public function test_authenticated_user_can_logout(): void
    {
        $user = User::create([
            'name' => 'ERP User',
            'email' => 'user@example.test',
            'password' => Hash::make('StrongPassword!123'),
        ]);

        $this->withHeader('Origin', 'http://localhost:3000')->actingAs($user, 'web')
            ->postJson('/api/v1/auth/logout')
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_authentication_me_endpoint_rejects_guests(): void
    {
        $this->withHeader('Origin', 'http://localhost:3000')->getJson('/api/v1/auth/me')->assertUnauthorized();
    }
}
