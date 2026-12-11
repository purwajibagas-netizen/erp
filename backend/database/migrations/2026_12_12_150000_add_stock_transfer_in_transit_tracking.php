<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('stock_balances', function (Blueprint $table): void {
            $table->decimal('qty_in_transit', 20, 6)->default(0)->after('on_hand');
        });

        Schema::table('stock_transfer_legs', function (Blueprint $table): void {
            // Preserve the FK-supporting leading-column index before replacing the composite unique index.
            $table->index('stock_transfer_id', 'stock_transfer_legs_transfer_id_idx');
            $table->dropUnique('stock_transfer_leg_once_unique');
            $table->foreignId('transfer_line_id')->nullable()->after('stock_transfer_id')->constrained('stock_transfer_lines')->restrictOnDelete();
            $table->decimal('quantity', 20, 6)->nullable()->after('warehouse_id');
            $table->foreignId('stock_ledger_id')->nullable()->after('quantity')->constrained('stock_ledger')->restrictOnDelete();
            $table->unique(['transfer_line_id', 'leg_type'], 'stock_transfer_line_leg_unique');
        });
    }

    public function down(): void
    {
        Schema::table('stock_transfer_legs', function (Blueprint $table): void {
            // Keep the FK indexed while dropping the composite unique index.
            $table->index('transfer_line_id', 'stock_transfer_legs_line_id_idx');
            $table->dropUnique('stock_transfer_line_leg_unique');
            $table->dropConstrainedForeignId('stock_ledger_id');
            $table->dropForeign(['transfer_line_id']);
            $table->dropIndex('stock_transfer_legs_line_id_idx');
            $table->dropColumn('transfer_line_id');
            $table->dropColumn('quantity');
            $table->unique(['stock_transfer_id', 'leg_type'], 'stock_transfer_leg_once_unique');
            $table->dropIndex('stock_transfer_legs_transfer_id_idx');
        });

        Schema::table('stock_balances', function (Blueprint $table): void {
            $table->dropColumn('qty_in_transit');
        });
    }
};
