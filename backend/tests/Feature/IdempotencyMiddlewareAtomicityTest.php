<?php

namespace Tests\\Feature;

use App\\Models\\User;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Route;
use Illuminate\\Support\\Str;
use RuntimeException;
use Tests\\TestCase;

class IdempotencyMiddlewareAtomicityTest extends TestCase
{
    use RefreshDatabase;

    public function test_business_writes_and_idempotency_claim_roll_back_together_when_downstream_throws(): void
    {
        $user = User::create([
            'name' => 'Idempotency Tester',
            'email' => 'idempotency-tester@example.test',
            'password' => 'StrongPassword!123',
        ]);

        Route::post('/__test/idempotency-atomicity', function () {
            DB::table('outbox_messages')->insert([
                'event_id' => (string) Str::uuid(),
                'event_type' => 'AtomicityProbe',
                'aggregate_type' => 'test',
                'aggregate_id' => 'atomicity-probe',
                'payload' => json_encode(['written' => true], JSON_THROW_ON_ERROR),
                'occurred_at' => now(),
                'available_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            throw new RuntimeException('Simulated failure after business write.');
        })->middleware(['web', 'idempotency']);

        $this->withoutExceptionHandling();

        try {
            $this->actingAs($user, 'web')
                ->withHeader('Idempotency-Key', 'atomicity-probe-0001')
                ->postJson('/__test/idempotency-atomicity');
            $this->fail('The simulated downstream exception should be propagated.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated failure after business write.', $exception->getMessage());
        }

        $this->assertDatabaseMissing('outbox_messages', ['aggregate_id' => 'atomicity-probe']);
        $this->assertDatabaseMissing('idempotency_keys', ['idempotency_key' => 'atomicity-probe-0001']);
    }

    public function test_same_key_with_different_payload_returns_conflict_without_replacing_original_response(): void
    {
        $user = User::create([
            'name' => 'Idempotency Tester',
            'email' => 'idempotency-conflict@example.test',
            'password' => 'StrongPassword!123',
        ]);

        Route::post('/__test/idempotency-payload', function () {
            return response()->json(['success' => true, 'value' => request('value')], 201);
        })->middleware(['web', 'idempotency']);

        $this->actingAs($user, 'web')
            ->withHeader('Idempotency-Key', 'payload-probe-0001')
            ->postJson('/__test/idempotency-payload', ['value' => 'first'])
            ->assertCreated()
            ->assertJsonPath('value', 'first');

        $this->withHeader('Idempotency-Key', 'payload-probe-0001')
            ->postJson('/__test/idempotency-payload', ['value' => 'different'])
            ->assertConflict()
            ->assertJsonPath('success', false);

        $completedAt = DB::table('idempotency_keys')
            ->where('idempotency_key', 'payload-probe-0001')
            ->value('completed_at');
        $this->assertNotNull($completedAt);
        $this->assertDatabaseHas('idempotency_keys', [
            'idempotency_key' => 'payload-probe-0001',
            'response_status' => 201,
        ]);
    }
}
