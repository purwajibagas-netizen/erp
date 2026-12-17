<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('three_way_match_allocation_serials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('three_way_match_allocation_id')->constrained('three_way_match_allocations', indexName: 'twmas_allocation_fk')->restrictOnDelete();
            $table->foreignId('goods_receipt_item_serial_id')->constrained('goods_receipt_item_serials', indexName: 'twmas_gr_serial_fk')->restrictOnDelete();
            $table->timestamps();
            $table->unique('goods_receipt_item_serial_id', 'twmas_serial_uq');
            $table->unique(['three_way_match_allocation_id', 'goods_receipt_item_serial_id'], 'twmas_allocation_serial_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('three_way_match_allocation_serials');
    }
};
