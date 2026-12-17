<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_condition_balances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stock_dimension_id')->constrained('stock_dimensions')->restrictOnDelete();
            $table->string('condition_code', 24);
            $table->decimal('quantity', 20, 6)->default(0);
            $table->timestamps();
            $table->unique(['stock_dimension_id', 'condition_code'], 'stock_condition_dimension_code_uq');
            $table->index(['condition_code', 'stock_dimension_id'], 'stock_condition_code_dimension_idx');
        });

        Schema::create('stock_condition_movements', function (Blueprint $table): void {
            $table->id();
            $table->uuid('event_id')->unique();
            $table->foreignId('stock_dimension_id')->constrained('stock_dimensions')->restrictOnDelete();
            $table->string('from_condition', 24)->nullable();
            $table->string('to_condition', 24)->nullable();
            $table->decimal('quantity', 20, 6);
            $table->string('source_type', 40);
            $table->unsignedBigInteger('source_id')->nullable();
            $table->unsignedBigInteger('source_line_id')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->json('metadata')->nullable();
            $table->dateTime('occurred_at');
            $table->timestamps();
            $table->index(['stock_dimension_id', 'occurred_at', 'id'], 'stock_condition_history_idx');
            $table->index(['source_type', 'source_id', 'source_line_id'], 'stock_condition_source_idx');
        });

        if (DB::table('stock_balances')->whereNull('stock_dimension_id')->exists()) {
            throw new RuntimeException('Cannot backfill stock conditions: a stock balance has no stock dimension.');
        }

        if (DB::table('stock_balances')->whereRaw(
            'COALESCE(qty_quarantine, 0) + COALESCE(qty_damaged, 0) > on_hand'
        )->exists()) {
            throw new RuntimeException('Cannot backfill stock conditions: quarantine and damaged quantities exceed physical on-hand.');
        }

        DB::table('stock_balances')
            ->select(['id', 'stock_dimension_id', 'on_hand', 'qty_quarantine', 'qty_damaged'])
            ->orderBy('id')
            ->chunkById(500, function ($balances): void {
                foreach ($balances as $balance) {
                    $available = DB::table('stock_balances')
                        ->where('id', $balance->id)
                        ->selectRaw('CAST(on_hand - COALESCE(qty_quarantine, 0) - COALESCE(qty_damaged, 0) AS DECIMAL(20, 6)) AS quantity')
                        ->value('quantity');

                    $now = now();
                    DB::table('stock_condition_balances')->insert([
                        ['stock_dimension_id' => $balance->stock_dimension_id, 'condition_code' => 'available', 'quantity' => $available, 'created_at' => $now, 'updated_at' => $now],
                        ['stock_dimension_id' => $balance->stock_dimension_id, 'condition_code' => 'quarantine', 'quantity' => $balance->qty_quarantine ?? '0.000000', 'created_at' => $now, 'updated_at' => $now],
                        ['stock_dimension_id' => $balance->stock_dimension_id, 'condition_code' => 'damaged', 'quantity' => $balance->qty_damaged ?? '0.000000', 'created_at' => $now, 'updated_at' => $now],
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_condition_movements');
        Schema::dropIfExists('stock_condition_balances');
    }
};
