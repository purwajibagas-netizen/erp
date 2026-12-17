<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_reconciliation_carry_forwards', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bank_account_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('journal_line_id')->unique()->constrained('journal_lines')->restrictOnDelete();
            $table->foreignId('source_import_id')->constrained('bank_statement_imports')->restrictOnDelete();
            $table->foreignId('cleared_by_statement_line_id')->nullable()->unique('bank_recon_carry_cleared_line_uq')->constrained('bank_statement_lines', 'id', 'bank_recon_carry_cleared_line_fk')->restrictOnDelete();
            $table->date('cleared_at')->nullable();
            $table->timestamps();
            $table->index(['bank_account_id', 'branch_id', 'cleared_at'], 'bank_recon_carry_open_idx');
        });

        Schema::table('bank_statement_imports', function (Blueprint $table): void {
            $table->json('closing_snapshot')->nullable()->after('closing_balance');
        });
    }

    public function down(): void
    {
        Schema::table('bank_statement_imports', function (Blueprint $table): void {
            $table->dropColumn('closing_snapshot');
        });
        Schema::dropIfExists('bank_reconciliation_carry_forwards');
    }
};
