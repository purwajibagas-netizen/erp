<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_bank_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('code', 64)->unique();
            $table->string('name', 180);
            $table->string('account_type', 40);
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->foreignId('gl_account_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['branch_id', 'is_active']);
        });

        Schema::create('cash_bank_transactions', function (Blueprint $table): void {
            $table->id();
            $table->string('transaction_no', 64)->unique();
            $table->foreignId('account_id')->constrained('cash_bank_accounts')->restrictOnDelete();
            $table->string('transaction_type', 40);
            $table->date('transaction_date');
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->decimal('exchange_rate', 20, 8)->nullable();
            $table->decimal('amount', 20, 4);
            $table->decimal('base_amount', 20, 4);
            $table->string('source_type', 100)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('status', 20);
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->timestamps();
            $table->index(['account_id', 'transaction_date', 'status']);
            $table->index(['source_type', 'source_id']);
        });

        Schema::create('bank_transfers', function (Blueprint $table): void {
            $table->id();
            $table->string('transfer_no', 64)->unique();
            $table->foreignId('from_account_id')->constrained('cash_bank_accounts')->restrictOnDelete();
            $table->foreignId('to_account_id')->constrained('cash_bank_accounts')->restrictOnDelete();
            $table->date('transfer_date');
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->decimal('amount', 20, 4);
            $table->decimal('fee_amount', 20, 4)->default(0);
            $table->string('status', 20);
            $table->timestamps();
            $table->index(['transfer_date', 'status']);
        });

        Schema::create('bank_reconciliations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained('cash_bank_accounts')->restrictOnDelete();
            $table->date('statement_start');
            $table->date('statement_end');
            $table->decimal('opening_balance', 20, 4);
            $table->decimal('closing_balance', 20, 4);
            $table->string('status', 20);
            $table->unsignedBigInteger('reconciled_by')->nullable();
            $table->timestamps();
            $table->index(['account_id', 'statement_start', 'statement_end']);
        });

        Schema::create('bank_reconciliation_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('reconciliation_id')->constrained('bank_reconciliations')->restrictOnDelete();
            $table->foreignId('bank_transaction_id')->nullable()->constrained('cash_bank_transactions')->restrictOnDelete();
            $table->date('statement_date');
            $table->string('statement_ref', 120)->nullable();
            $table->decimal('statement_amount', 20, 4);
            $table->string('match_status', 20);
            $table->timestamps();
            $table->index(['reconciliation_id', 'match_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_reconciliation_lines');
        Schema::dropIfExists('bank_reconciliations');
        Schema::dropIfExists('bank_transfers');
        Schema::dropIfExists('cash_bank_transactions');
        Schema::dropIfExists('cash_bank_accounts');
    }
};
