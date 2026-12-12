<?php

namespace Tests\Feature;

use App\Models\OutboxMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class OutboxPublisherTest extends TestCase
{
    use RefreshDatabase;

    public function test_failed_dispatch_keeps_message_pending_and_schedules_retry(): void
    {
        Event::listen('OutboxPublisherFailureProbe', function (): void {
            throw new \\RuntimeException('temporary dispatch failure');
        });

        $message = OutboxMessage::query()->create([
            'event_id' => (string) \\Illuminate\\Support\\Str::uuid(),
            'event_type' => 'OutboxPublisherFailureProbe',
            'aggregate_type' => 'test',
            'aggregate_id' => 'retry-123',
            'payload' => ['aggregate_id' => 'retry-123'],
            'occurred_at' => now(),
            'available_at' => now(),
        ]);

        $this->assertSame(1, Artisan::call('outbox:publish'));

        $message->refresh();

        $this->assertNull($message->published_at);
        $this->assertSame(1, (int) $message->attempts);
        $this->assertNotNull($message->last_error);
        $this->assertStringContainsString('temporary dispatch failure', $message->last_error);
        $this->assertTrue($message->available_at->greaterThan(now()));
    }

    public function test_pending_outbox_message_is_dispatched_and_marked_published(): void
    {
        $received = null;
        Event::listen('OutboxPublisherProbe', function (array $payload) use (&$received): void {
            $received = $payload;
        });

        $message = OutboxMessage::query()->create([
            'event_id' => (string) \Illuminate\Support\Str::uuid(),
            'event_type' => 'OutboxPublisherProbe',
            'aggregate_type' => 'test',
            'aggregate_id' => '123',
            'payload' => ['aggregate_id' => '123'],
            'occurred_at' => now(),
            'available_at' => now(),
        ]);

        $this->assertSame(0, Artisan::call('outbox:publish'));
        $this->assertSame('123', $received['aggregate_id']);
        $this->assertSame($message->event_id, $received['event_id']);

        $this->assertDatabaseHas('outbox_messages', [
            'id' => $message->id,
            'published_at' => $message->fresh()->published_at,
            'attempts' => 1,
            'last_error' => null,
        ]);
    }
}
