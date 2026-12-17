<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_mwa_balances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity_on_hand', 20, 6)->default(0);
            $table->decimal('inventory_value_base', 20, 4)->default(0);
            $table->decimal('average_unit_cost_base', 20, 8)->default(0);
            $table->timestamps();
            $table->unique(['warehouse_id', 'product_id'], 'inventory_mwa_warehouse_product_unique');
        });

        Schema::create('inventory_mwa_movements', function (Blueprint $table): void {
            $table->id();
            $table->uuid('event_id')->unique();
            $table->foreignId('mwa_balance_id')->constrained('inventory_mwa_balances')->restrictOnDelete();
            $table->foreignId('stock_ledger_id')->nullable()->constrained('stock_ledger')->restrictOnDelete();
            $table->foreignId('receipt_cost_resolution_id')->nullable()->constrained('inventory_receipt_cost_resolutions')->restrictOnDelete();
            $table->string('movement_type', 32);
            $table->decimal('quantity_in', 20, 6)->default(0);
            $table->decimal('quantity_out', 20, 6)->default(0);
            $table->decimal('unit_cost_base', 20, 8);
            $table->decimal('total_cost_base', 20, 4);
            $table->decimal('balance_quantity_after', 20, 6);
            $table->decimal('balance_value_after', 20, 4);
            $table->decimal('average_cost_after', 20, 8);
            $table->string('source_type', 40);
            $table->unsignedBigInteger('source_id')->nullable();
            $table->unsignedBigInteger('source_line_id')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('occurred_at');
            $table->timestamps();
            $table->index(['mwa_balance_id', 'occurred_at', 'id'], 'inventory_mwa_movement_history_idx');
            $table->index(['source_type', 'source_id', 'source_line_id'], 'inventory_mwa_movement_source_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_mwa_movements');
        Schema::dropIfExists('inventory_mwa_balances');
    }
};
