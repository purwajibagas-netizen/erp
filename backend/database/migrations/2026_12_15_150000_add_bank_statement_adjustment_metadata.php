<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bank_statement_lines', function (Blueprint $table): void {
            $table->string('adjustment_type', 30)->nullable()->after('matched_at');
            $table->foreignId('adjustment_account_id')->nullable()->after('adjustment_type')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->string('adjustment_reason', 500)->nullable()->after('adjustment_account_id');
            $table->foreignId('adjusted_by')->nullable()->after('adjustment_reason')->constrained('users')->restrictOnDelete();
            $table->dateTime('adjusted_at')->nullable()->after('adjusted_by');
        });
    }

    public function down(): void
    {
        Schema::table('bank_statement_lines', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('adjusted_by');
            $table->dropConstrainedForeignId('adjustment_account_id');
            $table->dropColumn(['adjustment_type', 'adjustment_reason', 'adjusted_at']);
        });
    }
};
