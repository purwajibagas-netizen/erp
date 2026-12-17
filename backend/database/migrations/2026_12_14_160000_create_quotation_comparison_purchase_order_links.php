<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotation_comparison_purchase_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('quotation_comparison_id')->constrained('quotation_comparisons', null, 'qc_po_comparison_fk')->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->foreignId('purchase_order_id')->unique()->constrained('purchase_orders')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['quotation_comparison_id', 'supplier_id'], 'qc_purchase_order_supplier_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_comparison_purchase_orders');
    }
};
