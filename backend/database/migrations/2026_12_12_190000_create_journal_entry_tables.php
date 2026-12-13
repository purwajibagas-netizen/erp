<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journal_entries', function (Blueprint $table): void {
            $table->id();
            $table->string('journal_no', 64)->unique();
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('period_id')->constrained('financial_periods')->restrictOnDelete();
            $table->date('journal_date');
            $table->string('description', 500);
            $table->foreignId('currency_id')->nullable()->constrained('currencies')->restrictOnDelete();
            $table->decimal('exchange_rate', 20, 8)->nullable();
            $table->string('status', 20)->default('draft');
            $table->string('source_type', 100)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->dateTime('posted_at')->nullable();
            $table->foreignId('reversed_entry_id')->nullable()
                ->constrained('journal_entries')->restrictOnDelete();
            $table->timestamps();
            $table->index(['branch_id', 'journal_date', 'status']);
            $table->index(['period_id', 'status']);
        });

        Schema::create('journal_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_entry_id')->constrained('journal_entries')->restrictOnDelete();
            $table->unsignedInteger('line_no');
            $table->foreignId('account_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('currency_id')->nullable()->constrained('currencies')->restrictOnDelete();
            $table->decimal('foreign_debit', 20, 4)->default(0);
            $table->decimal('foreign_credit', 20, 4)->default(0);
            $table->decimal('base_debit', 20, 4)->default(0);
            $table->decimal('base_credit', 20, 4)->default(0);
            $table->string('description', 500)->nullable();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->restrictOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['journal_entry_id', 'line_no']);
            $table->index(['account_id', 'branch_id']);
        });

        Schema::create('journal_source_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_entry_id')->constrained('journal_entries')->restrictOnDelete();
            $table->string('source_type', 100);
            $table->unsignedBigInteger('source_id');
            $table->unsignedBigInteger('source_line_id')->nullable();
            $table->string('source_role', 40);
            $table->timestamps();
            $table->unique(
                ['source_type', 'source_id', 'source_line_id', 'source_role'],
                'journal_source_links_source_unique'
            );
        });

        Schema::create('journal_reversals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('original_journal_id')->unique()
                ->constrained('journal_entries')->restrictOnDelete();
            $table->foreignId('reversal_journal_id')->unique()
                ->constrained('journal_entries')->restrictOnDelete();
            $table->string('reason', 500);
            $table->dateTime('reversed_at');
            $table->unsignedBigInteger('reversed_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_reversals');
        Schema::dropIfExists('journal_source_links');
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
    }
};
