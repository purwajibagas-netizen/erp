<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ap_open_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_invoice_id')->unique()->constrained('purchase_invoices')->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->foreignId('ap_account_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->date('invoice_date');
            $table->date('due_date')->nullable();
            $table->decimal('original_amount', 20, 4);
            $table->decimal('outstanding_amount', 20, 4);
            $table->string('status', 20)->default('open');
            $table->timestamps();
            $table->index(['supplier_id', 'status', 'due_date'], 'ap_open_supplier_due_idx');
            $table->index(['branch_id', 'status', 'due_date'], 'ap_open_branch_due_idx');
        });

        Schema::create('supplier_payments', function (Blueprint $table): void {
            $table->id();
            $table->string('payment_no', 190)->unique();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->foreignId('bank_account_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->foreignId('journal_entry_id')->unique()->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->date('payment_date');
            $table->decimal('amount', 20, 4);
            $table->string('payment_method', 30)->nullable();
            $table->string('reference_no', 100)->nullable();
            $table->string('status', 20)->default('posted');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['supplier_id', 'payment_date', 'status'], 'supplier_payments_supplier_date_idx');
            $table->index(['branch_id', 'payment_date'], 'supplier_payments_branch_date_idx');
        });

        Schema::create('supplier_payment_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('supplier_payment_id')->constrained()->restrictOnDelete();
            $table->foreignId('ap_open_item_id')->constrained('ap_open_items')->restrictOnDelete();
            $table->decimal('allocated_amount', 20, 4);
            $table->timestamps();
            $table->unique(['supplier_payment_id', 'ap_open_item_id'], 'supplier_payment_open_item_unique');
            $table->index('ap_open_item_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_payment_allocations');
        Schema::dropIfExists('supplier_payments');
        Schema::dropIfExists('ap_open_items');
    }
};
