<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_statement_imports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bank_account_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->date('statement_start_date');
            $table->date('statement_end_date');
            $table->string('file_name', 255);
            $table->unsignedInteger('row_count')->default(0);
            $table->unsignedInteger('matched_count')->default(0);
            $table->string('status', 20)->default('open');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['bank_account_id', 'statement_start_date', 'statement_end_date'], 'bank_import_account_period_idx');
        });

        Schema::create('bank_statement_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bank_statement_import_id')->constrained('bank_statement_imports')->restrictOnDelete();
            $table->foreignId('bank_account_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->date('transaction_date');
            $table->string('description', 500);
            $table->string('reference', 150)->nullable();
            $table->decimal('amount', 20, 4);
            $table->decimal('running_balance', 20, 4)->nullable();
            $table->char('fingerprint', 64);
            $table->foreignId('matched_journal_line_id')->nullable()->unique()->constrained('journal_lines')->restrictOnDelete();
            $table->foreignId('matched_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('matched_at')->nullable();
            $table->timestamps();
            $table->unique(['bank_account_id', 'fingerprint'], 'bank_statement_account_fingerprint_unique');
            $table->index(['bank_statement_import_id', 'transaction_date'], 'bank_stmt_import_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_statement_lines');
        Schema::dropIfExists('bank_statement_imports');
    }
};
