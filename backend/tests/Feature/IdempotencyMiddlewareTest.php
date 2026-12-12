<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class IdempotencyMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('idempotency_test_effects', function (Blueprint $table): void {
            $table->id();
            $table->string('payload');
        });

        Route::post('/_test/idempotency', function (Request $request) {
            DB::table('idempotency_test_effects')->insert([
                'payload' => (string) $request->input('value'),
            ]);

            return response()->json([
                'success' => true,
                'effect_count' => DB::table('idempotency_test_effects')->count(),
            ], 201);
        })->middleware(['auth:sanctum', 'idempotency'])->name('tests.idempotency.store');
    }


    public function test_all_authenticated_api_write_routes_use_idempotency_middleware(): void
    {
        $exemptRoutes = [
            'api/auth/login',
            'api/auth/logout',
        ];
        $unprotectedWrites = [];

        foreach (app('router')->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/')) {
                continue;
            }

            $mutatingMethods = array_intersect($route->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']);
            if ($mutatingMethods === [] || in_array($route->uri(), $exemptRoutes, true)) {
                continue;
            }

            if (! in_array('auth:sanctum', $route->gatherMiddleware(), true)) {
                continue;
            }

            if (! in_array('idempotency', $route->gatherMiddleware(), true)) {
                $unprotectedWrites[] = implode('|', $mutatingMethods).' '.$route->uri();
            }
        }

        self::assertSame([], $unprotectedWrites, 'Authenticated API write routes must enforce idempotency.');
    }

    public function test_same_key_and_payload_replays_successful_response_without_repeating_effect(): void
    {
        $actor = User::query()->create([
            'name' => 'Idempotency Operator',
            'email' => 'idempotency-operator@example.test',
            'password' => 'StrongPassword!123',
        ]);

        $this->actingAs($actor, 'web')
            ->withHeader('Idempotency-Key', 'same-request-key-001')
            ->postJson('/_test/idempotency', ['value' => 'first'])
            ->assertCreated()
            ->assertJsonPath('effect_count', 1);

        $this->withHeader('Idempotency-Key', 'same-request-key-001')
            ->postJson('/_test/idempotency', ['value' => 'first'])
            ->assertCreated()
            ->assertJsonPath('effect_count', 1);

        $this->assertDatabaseCount('idempotency_test_effects', 1);
    }

    public function test_same_key_with_different_payload_returns_conflict_without_repeating_effect(): void
    {
        $actor = User::query()->create([
            'name' => 'Idempotency Operator',
            'email' => 'idempotency-conflict@example.test',
            'password' => 'StrongPassword!123',
        ]);

        $this->actingAs($actor, 'web')
            ->withHeader('Idempotency-Key', 'payload-conflict-key-01')
            ->postJson('/_test/idempotency', ['value' => 'first'])
            ->assertCreated();

        $this->withHeader('Idempotency-Key', 'payload-conflict-key-01')
            ->postJson('/_test/idempotency', ['value' => 'different'])
            ->assertConflict()
            ->assertJsonPath('success', false);

        $this->assertDatabaseCount('idempotency_test_effects', 1);
        $this->assertDatabaseHas('idempotency_test_effects', ['payload' => 'first']);
    }

    public function test_idempotency_scope_is_isolated_per_authenticated_actor(): void
    {
        $firstActor = User::query()->create([
            'name' => 'First Operator',
            'email' => 'idempotency-first@example.test',
            'password' => 'StrongPassword!123',
        ]);
        $secondActor = User::query()->create([
            'name' => 'Second Operator',
            'email' => 'idempotency-second@example.test',
            'password' => 'StrongPassword!123',
        ]);

        $this->actingAs($firstActor, 'web')
            ->withHeader('Idempotency-Key', 'actor-scope-key-0001')
            ->postJson('/_test/idempotency', ['value' => 'first'])
            ->assertCreated();

        $this->actingAs($secondActor, 'web')
            ->withHeader('Idempotency-Key', 'actor-scope-key-0001')
            ->postJson('/_test/idempotency', ['value' => 'second'])
            ->assertCreated()
            ->assertJsonPath('effect_count', 2);

        $this->assertDatabaseCount('idempotency_test_effects', 2);
    }
}
