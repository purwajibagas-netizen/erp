<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goods_receipt_item_serials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('goods_receipt_item_id')->constrained('goods_receipt_items')->restrictOnDelete();
            $table->foreignId('serial_id')->constrained('serial_numbers')->restrictOnDelete();
            $table->foreignId('stock_dimension_id')->constrained('stock_dimensions')->restrictOnDelete();
            $table->timestamps();
            $table->unique('serial_id', 'goods_receipt_item_serial_serial_unique');
            $table->unique(['goods_receipt_item_id', 'serial_id'], 'goods_receipt_item_serial_pair_unique');
            $table->index('stock_dimension_id', 'goods_receipt_item_serial_dimension_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goods_receipt_item_serials');
    }
};
