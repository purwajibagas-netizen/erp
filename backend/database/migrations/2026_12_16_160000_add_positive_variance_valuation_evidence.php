<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_opname_items', function (Blueprint $table): void {
            $table->decimal('positive_variance_unit_cost_base', 20, 8)->nullable();
            $table->string('positive_variance_source_reference', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('stock_opname_items', function (Blueprint $table): void {
            $table->dropColumn(['positive_variance_unit_cost_base', 'positive_variance_source_reference']);
        });
    }
};
