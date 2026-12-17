<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('match_dispute_events')) {
            Schema::create('match_dispute_events', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('match_dispute_id')->constrained('match_disputes')->restrictOnDelete();
                $table->string('event_type', 40);
                $table->string('from_status', 24)->nullable();
                $table->string('to_status', 24)->nullable();
                $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
                $table->json('details')->nullable();
                $table->dateTime('occurred_at');
                $table->index(['match_dispute_id', 'occurred_at'], 'md_events_dispute_time_idx');
            });
        }

        // Preserve a truthful baseline for disputes created before the event log existed.
        // Actor is intentionally null because the legacy dispute row has no creator column.
        DB::table('match_disputes')
            ->whereNotExists(function ($query): void {
                $query->select(DB::raw(1))
                    ->from('match_dispute_events')
                    ->whereColumn('match_dispute_events.match_dispute_id', 'match_disputes.id');
            })
            ->orderBy('id')
            ->chunkById(500, function ($disputes): void {
                foreach ($disputes as $dispute) {
                    DB::table('match_dispute_events')->insert([
                        'match_dispute_id' => $dispute->id,
                        'event_type' => 'LEGACY_DISPUTE_BACKFILLED',
                        'from_status' => null,
                        'to_status' => $dispute->status,
                        'actor_id' => null,
                        'details' => json_encode(['source' => 'legacy_match_disputes', 'historical_actor_unavailable' => true]),
                        'occurred_at' => $dispute->created_at,
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('match_dispute_events');
    }
};
