<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Throwable;

class PublishOutboxMessages extends Command
{
    protected $signature = 'outbox:publish {--limit=100 : Maximum number of messages to process}';

    protected $description = 'Publish pending transactional outbox messages to the Laravel event dispatcher';

    public function handle(Dispatcher $events): int
    {
        $limit = max(1, min(1000, (int) $this->option('limit')));
        $ids = DB::table('outbox_messages')
            ->whereNull('published_at')
            ->where('available_at', '<=', now())
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        $published = 0;
        $failed = 0;

        foreach ($ids as $id) {
            $message = DB::transaction(function () use ($id): ?object {
                $row = DB::table('outbox_messages')
                    ->where('id', $id)
                    ->whereNull('published_at')
                    ->where('available_at', '<=', now())
                    ->lockForUpdate()
                    ->first();

                if ($row === null) {
                    return null;
                }

                DB::table('outbox_messages')
                    ->where('id', $id)
                    ->update([
                        'attempts' => DB::raw('attempts + 1'),
                        'available_at' => now()->addMinutes(5),
                        'updated_at' => now(),
                    ]);

                return $row;
            });

            if ($message === null) {
                continue;
            }

            $attempt = (int) $message->attempts + 1;

            try {
                $payload = json_decode($message->payload, true, 512, JSON_THROW_ON_ERROR);
                $events->dispatch($message->event_type, [$payload + ['event_id' => $message->event_id]]);

                DB::table('outbox_messages')
                    ->where('id', $id)
                    ->update([
                        'published_at' => now(),
                        'last_error' => null,
                        'updated_at' => now(),
                    ]);

                $published++;
            } catch (Throwable $exception) {
                $delaySeconds = min(3600, 60 * (2 ** min($attempt - 1, 6)));

                DB::table('outbox_messages')
                    ->where('id', $id)
                    ->update([
                        'available_at' => now()->addSeconds($delaySeconds),
                        'last_error' => substr($exception->getMessage(), 0, 2000),
                        'updated_at' => now(),
                    ]);

                report($exception);
                $failed++;
            }
        }

        $this->info("Outbox published: {$published}; failed: {$failed}.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
