<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_return_item_serials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_return_item_id')->constrained('purchase_return_items')->cascadeOnDelete();
            $table->foreignId('goods_receipt_item_serial_id')->constrained('goods_receipt_item_serials')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['purchase_return_item_id', 'goods_receipt_item_serial_id'], 'purchase_return_item_serial_unique');
            $table->index('goods_receipt_item_serial_id', 'purchase_return_serial_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_return_item_serials');
    }
};
