<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_opnames', function (Blueprint $table): void {
            $table->id();
            $table->string('opname_no', 80)->unique('stock_opname_number_unique');
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->string('count_mode', 16);
            $table->string('status', 32)->default('draft');
            $table->dateTime('cutoff_at')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('approved_at')->nullable();
            $table->dateTime('posted_at')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->uuid('posting_uuid')->nullable()->unique('stock_opname_posting_uuid_uq');
            $table->text('notes')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestamps();
            $table->index(['warehouse_id', 'status'], 'stock_opname_wh_status_idx');
            $table->index(['branch_id', 'created_at'], 'stock_opname_branch_created_idx');
        });

        Schema::create('stock_opname_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stock_opname_id')->constrained('stock_opnames')->restrictOnDelete();
            $table->foreignId('stock_dimension_id')->constrained('stock_dimensions')->restrictOnDelete();
            $table->decimal('cutoff_on_hand', 20, 6)->default(0);
            $table->decimal('counted_quantity', 20, 6)->nullable();
            $table->dateTime('counted_at')->nullable();
            $table->foreignId('counted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->decimal('movement_delta_at_count', 20, 6)->nullable();
            $table->decimal('expected_at_count', 20, 6)->nullable();
            $table->decimal('variance_quantity', 20, 6)->nullable();
            $table->decimal('recount_quantity', 20, 6)->nullable();
            $table->dateTime('recounted_at')->nullable();
            $table->foreignId('recounted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('count_status', 24)->default('pending');
            $table->text('variance_reason')->nullable();
            $table->timestamps();
            $table->unique(['stock_opname_id', 'stock_dimension_id'], 'stock_opname_dimension_uq');
            $table->index(['stock_opname_id', 'count_status'], 'stock_opname_item_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_opname_items');
        Schema::dropIfExists('stock_opnames');
    }
};
