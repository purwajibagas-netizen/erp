<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_balances', function (Blueprint $table): void {
            $table->decimal('reserved_quantity', 20, 6)->default(0)->after('on_hand');
        });

        Schema::create('stock_reservations', function (Blueprint $table): void {
            $table->id();
            $table->string('reservation_no', 80)->unique();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->string('source_type', 40);
            $table->unsignedBigInteger('source_id');
            $table->unsignedBigInteger('source_line_id');
            $table->foreignId('stock_balance_id')->constrained('stock_balances')->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->unsignedBigInteger('variant_key')->default(0);
            $table->decimal('qty_reserved', 20, 6);
            $table->decimal('qty_fulfilled', 20, 6)->default(0);
            $table->decimal('qty_released', 20, 6)->default(0);
            $table->string('status', 24)->default('active');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('released_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('released_at')->nullable();
            $table->dateTime('last_fulfilled_at')->nullable();
            $table->timestamps();
            $table->unique(['source_type', 'source_line_id', 'warehouse_id', 'product_id', 'variant_key'], 'stock_reservation_source_dimension_unique');
            $table->index(['stock_balance_id', 'status'], 'stock_reservation_balance_status_idx');
            $table->index(['branch_id', 'warehouse_id', 'status'], 'stock_reservation_scope_status_idx');
            $table->index(['source_type', 'source_id'], 'stock_reservation_source_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_reservations');
        Schema::table('stock_balances', function (Blueprint $table): void {
            $table->dropColumn('reserved_quantity');
        });
    }
};
