<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_cost_layers', function (Blueprint $table): void {
            // Preserve the FK support index before replacing the composite unique constraint.
            $table->index('receipt_cost_resolution_id', 'icl_res_id_idx');
            $table->dropUnique('icl_res_dim_uq');
            $table->foreignId('source_cost_layer_id')->nullable()->after('receipt_cost_resolution_id')
                ->constrained('inventory_cost_layers')->restrictOnDelete();
            $table->index(['receipt_cost_resolution_id', 'stock_dimension_id'], 'inventory_cost_layer_resolution_dimension_idx');
        });

        Schema::create('inventory_transfer_cost_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stock_transfer_id')->constrained('stock_transfers', indexName: 'itca_transfer_fk')->restrictOnDelete();
            $table->foreignId('transfer_line_id')->constrained('stock_transfer_lines', indexName: 'itca_line_fk')->restrictOnDelete();
            $table->foreignId('source_cost_layer_id')->constrained('inventory_cost_layers', indexName: 'itca_src_layer_fk')->restrictOnDelete();
            $table->foreignId('source_stock_ledger_id')->constrained('stock_ledger', indexName: 'itca_src_ledger_fk')->restrictOnDelete();
            $table->foreignId('destination_stock_ledger_id')->nullable()->constrained('stock_ledger', indexName: 'itca_dst_ledger_fk')->restrictOnDelete();
            $table->foreignId('destination_cost_layer_id')->nullable()->constrained('inventory_cost_layers', indexName: 'itca_dst_layer_fk')->restrictOnDelete();
            $table->decimal('quantity', 20, 6);
            $table->decimal('unit_cost_base', 20, 8);
            $table->decimal('total_cost_base', 20, 4);
            $table->string('status', 16)->default('in_transit');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('dispatched_at');
            $table->dateTime('received_at')->nullable();
            $table->timestamps();
            $table->unique(['transfer_line_id', 'source_cost_layer_id'], 'inventory_transfer_cost_line_layer_unique');
            $table->unique('destination_cost_layer_id', 'inventory_transfer_cost_destination_layer_unique');
            $table->index(['stock_transfer_id', 'status'], 'inventory_transfer_cost_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_transfer_cost_allocations');
        Schema::table('inventory_cost_layers', function (Blueprint $table): void {
            $table->dropIndex('inventory_cost_layer_resolution_dimension_idx');
            $table->dropConstrainedForeignId('source_cost_layer_id');
            $table->unique(['receipt_cost_resolution_id', 'stock_dimension_id'], 'icl_res_dim_uq');
            $table->dropIndex('icl_res_id_idx');
        });
    }
};
