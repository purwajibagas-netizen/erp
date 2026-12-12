<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_transfer_lines', function (Blueprint $table): void {
            $table->foreignId('source_location_id')->nullable()->after('serial_id')->constrained('warehouse_locations')->restrictOnDelete();
            $table->foreignId('destination_location_id')->nullable()->after('source_location_id')->constrained('warehouse_locations')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('stock_transfer_lines', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('destination_location_id');
            $table->dropConstrainedForeignId('source_location_id');
        });
    }
};
