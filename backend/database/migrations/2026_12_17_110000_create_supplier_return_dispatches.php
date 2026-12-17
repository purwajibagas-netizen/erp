<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('supplier_return_dispatches', function (Blueprint $table): void {
            $table->id();
            $table->string('document_no', 70)->unique();
            $table->foreignId('purchase_return_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->dateTime('dispatched_at');
            $table->foreignId('dispatched_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
        Schema::create('supplier_return_dispatch_serials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('supplier_return_dispatch_id')->constrained('supplier_return_dispatches')->restrictOnDelete();
            $table->foreignId('purchase_return_item_serial_id')->unique()->constrained('purchase_return_item_serials')->restrictOnDelete();
            $table->foreignId('stock_ledger_id')->unique()->constrained('stock_ledger')->restrictOnDelete();
            $table->foreignId('cost_layer_id')->constrained('inventory_cost_layers')->restrictOnDelete();
            $table->foreignId('serial_id')->constrained('serial_numbers')->restrictOnDelete();
            $table->decimal('quantity', 20, 6)->default(1);
            $table->decimal('unit_cost_base', 20, 8);
            $table->decimal('total_cost_base', 20, 4);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_return_dispatch_serials');
        Schema::dropIfExists('supplier_return_dispatches');
    }
};
