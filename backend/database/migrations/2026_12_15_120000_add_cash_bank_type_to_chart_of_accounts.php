<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chart_of_accounts', function (Blueprint $table): void {
            $table->string('cash_bank_type', 10)->nullable()->after('normal_balance');
            $table->index(['cash_bank_type', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::table('chart_of_accounts', function (Blueprint $table): void {
            $table->dropIndex(['cash_bank_type', 'is_active']);
            $table->dropColumn('cash_bank_type');
        });
    }
};
