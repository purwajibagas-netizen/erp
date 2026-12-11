<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_balances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->unsignedBigInteger('variant_key')->default(0);
            $table->decimal('on_hand', 20, 6)->default(0);
            $table->timestamps();
            $table->unique(['warehouse_id', 'product_id', 'variant_key'], 'stock_balance_dimension_unique');
            $table->index(['product_id', 'warehouse_id']);
        });

        Schema::create('stock_ledger', function (Blueprint $table): void {
            $table->id();
            $table->uuid('event_id')->unique();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->string('movement_type', 32);
            $table->decimal('quantity_delta', 20, 6);
            $table->string('source_type', 40)->default('manual_adjustment');
            $table->string('source_reference', 100)->nullable();
            $table->string('reason', 500);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('occurred_at');
            $table->timestamps();
            $table->index(['warehouse_id', 'product_id', 'occurred_at'], 'stock_ledger_lookup_idx');
            $table->index(['source_type', 'source_reference'], 'stock_ledger_source_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_ledger');
        Schema::dropIfExists('stock_balances');
    }
};
