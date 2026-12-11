<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneIdempotencyKeys extends Command
{
    protected $signature = 'idempotency:prune {--limit=10000 : Maximum number of expired keys to delete}';

    protected $description = 'Delete expired idempotency response records';

    public function handle(): int
    {
        $limit = max(1, min(100000, (int) $this->option('limit')));
        $ids = DB::table('idempotency_keys')
            ->where('expires_at', '<=', now())
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        $deleted = $ids->isEmpty()
            ? 0
            : DB::table('idempotency_keys')->whereIn('id', $ids)->delete();

        $this->info("Expired idempotency keys deleted: {$deleted}.");

        return self::SUCCESS;
    }
}
