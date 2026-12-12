<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class IdempotencyKeyPruneTest extends TestCase
{
    use RefreshDatabase;

    public function test_prune_command_deletes_only_expired_idempotency_keys(): void
    {
        DB::table('idempotency_keys')->insert([
            'scope_key' => 'user:1:POST:orders',
            'idempotency_key' => 'expired-key-0001',
            'request_hash' => str_repeat('a', 64),
            'expires_at' => now()->subMinute(),
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);

        DB::table('idempotency_keys')->insert([
            'scope_key' => 'user:1:POST:orders',
            'idempotency_key' => 'active-key-0001',
            'request_hash' => str_repeat('b', 64),
            'expires_at' => now()->addDay(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame(0, Artisan::call('idempotency:prune'));
        $this->assertDatabaseMissing('idempotency_keys', ['idempotency_key' => 'expired-key-0001']);
        $this->assertDatabaseHas('idempotency_keys', ['idempotency_key' => 'active-key-0001']);
    }
}
