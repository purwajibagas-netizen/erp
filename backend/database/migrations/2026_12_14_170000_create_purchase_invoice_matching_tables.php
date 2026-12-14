<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('purchase_invoices', function (Blueprint $table): void {
            $table->id();
            $table->string('document_no', 60)->unique();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->string('supplier_invoice_no', 100);
            $table->date('invoice_date');
            $table->date('due_date')->nullable();
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->decimal('exchange_rate', 20, 8)->default(1);
            $table->string('status', 24)->default('draft');
            $table->string('matching_status', 24)->default('unmatched');
            $table->decimal('subtotal', 20, 4)->default(0);
            $table->decimal('tax_total', 20, 4)->default(0);
            $table->decimal('grand_total', 20, 4)->default(0);
            $table->dateTime('posted_at')->nullable();
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['supplier_id', 'supplier_invoice_no'], 'purchase_invoice_supplier_number_unique');
            $table->index(['branch_id', 'status', 'invoice_date']);
        });

        Schema::create('purchase_invoice_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_invoice_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('line_no');
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('qty', 20, 6);
            $table->decimal('unit_price', 20, 4);
            $table->foreignId('tax_code_id')->nullable();
            $table->decimal('line_total', 20, 4);
            $table->timestamps();
            $table->unique(['purchase_invoice_id', 'line_no']);
            $table->index(['product_id', 'unit_id']);
        });

        Schema::create('three_way_match_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_invoice_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_order_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('goods_receipt_item_id')->constrained()->restrictOnDelete();
            $table->decimal('matched_qty', 20, 6);
            $table->decimal('matched_amount', 20, 4);
            $table->decimal('variance_qty', 20, 6)->default(0);
            $table->decimal('variance_amount', 20, 4)->default(0);
            $table->string('result_status', 24)->default('matched');
            $table->timestamps();
            $table->unique(['purchase_invoice_item_id', 'purchase_order_item_id', 'goods_receipt_item_id'], 'three_way_match_allocation_unique');
            $table->index(['purchase_order_item_id', 'goods_receipt_item_id'], 'three_way_match_source_idx');
        });

        Schema::create('match_disputes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('match_allocation_id')->nullable()->constrained('three_way_match_allocations')->restrictOnDelete();
            $table->string('reason_code', 60);
            $table->json('variance_detail')->nullable();
            $table->string('status', 24)->default('open');
            $table->foreignId('resolved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['purchase_invoice_id', 'status']);
        });
    }

    public function down(): void {
        Schema::dropIfExists('match_disputes');
        Schema::dropIfExists('three_way_match_allocations');
        Schema::dropIfExists('purchase_invoice_items');
        Schema::dropIfExists('purchase_invoices');
    }
};
