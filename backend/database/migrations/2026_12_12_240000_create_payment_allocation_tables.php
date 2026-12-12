<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_receipt_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_receipt_id')->constrained()->restrictOnDelete();
            $table->foreignId('sales_invoice_id')->constrained()->restrictOnDelete();
            $table->decimal('allocated_amount', 20, 4);
            $table->timestamps();
            $table->unique(['customer_receipt_id', 'sales_invoice_id']);
            $table->index(['sales_invoice_id']);
        });

        Schema::create('supplier_payment_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('supplier_payment_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_invoice_id')->constrained()->restrictOnDelete();
            $table->decimal('allocated_amount', 20, 4);
            $table->timestamps();
            $table->unique(['supplier_payment_id', 'purchase_invoice_id']);
            $table->index(['purchase_invoice_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_payment_allocations');
        Schema::dropIfExists('customer_receipt_allocations');
    }
};
