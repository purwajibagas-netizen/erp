<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_returns', function (Blueprint $table): void {
            $table->id();
            $table->string('document_no', 60)->unique();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('goods_receipt_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_invoice_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->date('return_date');
            $table->string('status', 24)->default('draft');
            $table->decimal('creditable_amount', 20, 4)->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
            $table->index(['branch_id', 'status', 'return_date'], 'purchase_returns_branch_status_date_idx');
            $table->index(['supplier_id', 'status'], 'purchase_returns_supplier_status_idx');
        });

        Schema::create('purchase_return_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('goods_receipt_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_order_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->foreignId('stock_dimension_id')->nullable()->constrained('stock_dimensions')->restrictOnDelete();
            $table->decimal('received_quantity_snapshot', 20, 6);
            $table->decimal('return_quantity', 20, 6);
            $table->string('disposition', 24);
            $table->string('condition_code', 32);
            $table->boolean('previously_issued')->default(false);
            $table->boolean('previously_used')->default(false);
            $table->boolean('partially_consumed')->default(false);
            $table->string('inspection_outcome', 32);
            $table->text('inspection_reason');
            $table->json('evidence')->nullable();
            $table->foreignId('inspected_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('inspected_at');
            $table->decimal('unit_price_snapshot', 20, 4);
            $table->decimal('creditable_amount', 20, 4);
            $table->decimal('base_unit_cost_snapshot', 20, 8)->nullable();
            $table->decimal('base_total_cost_snapshot', 20, 4)->nullable();
            $table->timestamps();
            $table->index(['goods_receipt_item_id', 'purchase_return_id'], 'purchase_return_source_line_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_return_items');
        Schema::dropIfExists('purchase_returns');
    }
};
