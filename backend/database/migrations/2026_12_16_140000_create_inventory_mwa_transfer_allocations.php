<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_mwa_transfer_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stock_transfer_id')->constrained(indexName: 'imta_transfer_fk')->restrictOnDelete();
            $table->foreignId('transfer_line_id')->constrained('stock_transfer_lines', indexName: 'imta_line_fk')->restrictOnDelete();
            $table->foreignId('source_stock_ledger_id')->constrained('stock_ledger', indexName: 'imta_src_ledger_fk')->restrictOnDelete();
            $table->foreignId('destination_stock_ledger_id')->nullable()->constrained('stock_ledger', indexName: 'imta_dst_ledger_fk')->restrictOnDelete();
            $table->decimal('quantity', 20, 6);
            $table->decimal('unit_cost_base', 20, 8);
            $table->decimal('total_cost_base', 20, 4);
            $table->string('status', 16)->default('in_transit');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('dispatched_at');
            $table->dateTime('received_at')->nullable();
            $table->timestamps();
            $table->unique('transfer_line_id', 'inventory_mwa_transfer_line_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_mwa_transfer_allocations');
    }
};
