<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_transfer_lines', function (Blueprint $table): void {
            $table->foreignId('serial_id')->nullable()->after('batch_id')->constrained('serial_numbers')->restrictOnDelete();
            $table->index('serial_id', 'stock_transfer_lines_serial_idx');
        });
    }

    public function down(): void
    {
        Schema::table('stock_transfer_lines', function (Blueprint $table): void {
            $table->dropIndex('stock_transfer_lines_serial_idx');
            $table->dropConstrainedForeignId('serial_id');
        });
    }
};
