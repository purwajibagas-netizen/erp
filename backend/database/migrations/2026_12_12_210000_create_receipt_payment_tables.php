<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_methods', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 120);
            $table->string('method_type', 40);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('customer_receipts', function (Blueprint $table): void {
            $table->id();
            $table->string('document_no', 64)->unique();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->date('receipt_date');
            $table->foreignId('payment_method_id')->constrained('payment_methods')->restrictOnDelete();
            $table->foreignId('cash_bank_account_id')->constrained('cash_bank_accounts')->restrictOnDelete();
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->decimal('exchange_rate', 20, 8)->nullable();
            $table->decimal('amount', 20, 4);
            $table->string('status', 20)->default('draft');
            $table->string('reference_no', 120)->nullable();
            $table->timestamps();
            $table->index(['branch_id', 'receipt_date', 'status']);
            $table->index(['customer_id', 'receipt_date']);
        });

        Schema::create('supplier_payments', function (Blueprint $table): void {
            $table->id();
            $table->string('document_no', 64)->unique();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->date('payment_date');
            $table->foreignId('payment_method_id')->constrained('payment_methods')->restrictOnDelete();
            $table->foreignId('cash_bank_account_id')->constrained('cash_bank_accounts')->restrictOnDelete();
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->decimal('exchange_rate', 20, 8)->nullable();
            $table->decimal('amount', 20, 4);
            $table->string('status', 20)->default('draft');
            $table->string('reference_no', 120)->nullable();
            $table->timestamps();
            $table->index(['branch_id', 'payment_date', 'status']);
            $table->index(['supplier_id', 'payment_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_payments');
        Schema::dropIfExists('customer_receipts');
        Schema::dropIfExists('payment_methods');
    }
};
