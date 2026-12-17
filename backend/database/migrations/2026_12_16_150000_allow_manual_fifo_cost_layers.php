<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_cost_layers', function (Blueprint $table): void {
            $table->foreignId('receipt_cost_resolution_id')->nullable()->change();
            $table->foreignId('goods_receipt_item_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('inventory_cost_layers')->whereNull('receipt_cost_resolution_id')->orWhereNull('goods_receipt_item_id')->exists()) {
            throw new RuntimeException('Cannot restore mandatory receipt references while manual adjustment cost layers exist.');
        }
        Schema::table('inventory_cost_layers', function (Blueprint $table): void {
            $table->foreignId('receipt_cost_resolution_id')->nullable(false)->change();
            $table->foreignId('goods_receipt_item_id')->nullable(false)->change();
        });
    }
};
