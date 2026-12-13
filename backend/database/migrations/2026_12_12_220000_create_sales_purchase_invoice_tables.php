<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_invoices', function (Blueprint $table): void {
            $table->id();
            $table->string('document_no', 64)->unique();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->date('invoice_date');
            $table->date('due_date');
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->decimal('exchange_rate', 20, 8);
            $table->string('status', 24)->default('draft');
            $table->decimal('subtotal', 20, 4)->default(0);
            $table->decimal('discount_total', 20, 4)->default(0);
            $table->decimal('tax_total', 20, 4)->default(0);
            $table->decimal('grand_total', 20, 4)->default(0);
            $table->dateTime('posted_at')->nullable();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->timestamps();
            $table->index(['branch_id', 'status', 'invoice_date']);
            $table->index(['customer_id', 'due_date']);
        });

        Schema::create('sales_invoice_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sales_invoice_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('line_no');
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->string('description', 500)->nullable();
            $table->decimal('qty', 20, 6);
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('unit_price', 20, 4);
            $table->decimal('discount', 20, 4)->default(0);
            $table->foreignId('tax_code_id')->nullable();
            $table->decimal('line_total', 20, 4);
            $table->timestamps();
            $table->unique(['sales_invoice_id', 'line_no']);
        });

        // Strong foreign keys replace the logical polymorphic source link in the specification.
        Schema::create('invoice_source_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sales_invoice_item_id')->constrained('sales_invoice_items')->cascadeOnDelete();
            $table->foreignId('sales_order_item_id')->nullable()->constrained('sales_order_items')->restrictOnDelete();
            $table->foreignId('delivery_order_item_id')->nullable()->constrained('delivery_order_items')->restrictOnDelete();
            $table->decimal('allocated_qty', 20, 6);
            $table->decimal('allocated_amount', 20, 4);
            $table->timestamps();
            $table->index(['sales_order_item_id']);
            $table->index(['delivery_order_item_id']);
        });

        Schema::create('purchase_invoices', function (Blueprint $table): void {
            $table->id();
            $table->string('document_no', 64)->unique();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->string('supplier_invoice_no', 120);
            $table->date('invoice_date');
            $table->date('due_date');
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->decimal('exchange_rate', 20, 8);
            $table->string('status', 24)->default('draft');
            $table->decimal('subtotal', 20, 4)->default(0);
            $table->decimal('tax_total', 20, 4)->default(0);
            $table->decimal('grand_total', 20, 4)->default(0);
            $table->string('matching_status', 24)->default('unmatched');
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->timestamps();
            $table->index(['branch_id', 'status', 'invoice_date']);
            $table->index(['supplier_id', 'due_date']);
            $table->index(['supplier_id', 'supplier_invoice_no']);
        });

        Schema::create('purchase_invoice_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_invoice_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('line_no');
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->decimal('qty', 20, 6);
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('unit_price', 20, 4);
            $table->foreignId('tax_code_id')->nullable();
            $table->decimal('line_total', 20, 4);
            $table->timestamps();
            $table->unique(['purchase_invoice_id', 'line_no']);
        });

        Schema::create('three_way_match_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_invoice_item_id')->constrained('purchase_invoice_items')->cascadeOnDelete();
            $table->foreignId('purchase_order_item_id')->constrained('purchase_order_items')->restrictOnDelete();
            $table->foreignId('goods_receipt_item_id')->constrained('goods_receipt_items')->restrictOnDelete();
            $table->decimal('matched_qty', 20, 6);
            $table->decimal('matched_amount', 20, 4);
            $table->decimal('variance_qty', 20, 6)->default(0);
            $table->decimal('variance_amount', 20, 4)->default(0);
            $table->string('result_status', 24);
            $table->timestamps();
            $table->index(['purchase_invoice_item_id']);
            $table->index(['purchase_order_item_id']);
            $table->index(['goods_receipt_item_id']);
        });

        Schema::create('match_disputes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('match_allocation_id')->nullable()->constrained('three_way_match_allocations')->restrictOnDelete();
            $table->string('reason_code', 64);
            $table->json('variance_detail')->nullable();
            $table->string('status', 24);
            $table->unsignedBigInteger('resolved_by')->nullable();
            $table->dateTime('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['purchase_invoice_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('match_disputes');
        Schema::dropIfExists('three_way_match_allocations');
        Schema::dropIfExists('purchase_invoice_items');
        Schema::dropIfExists('purchase_invoices');
        Schema::dropIfExists('invoice_source_allocations');
        Schema::dropIfExists('sales_invoice_items');
        Schema::dropIfExists('sales_invoices');
    }
};
