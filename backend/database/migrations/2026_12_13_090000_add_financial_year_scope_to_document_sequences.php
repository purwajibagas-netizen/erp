<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_sequences', function (Blueprint $table): void {
            $table->foreignId('financial_year_id')
                ->nullable()
                ->after('branch_id')
                ->constrained('financial_years')
                ->restrictOnDelete();

            $table->dropUnique('document_sequences_scope_unique');
            $table->unique(
                ['document_type', 'branch_id', 'financial_year_id', 'period_format', 'reset_policy'],
                'document_sequences_fiscal_scope_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('document_sequences', function (Blueprint $table): void {
            $table->dropUnique('document_sequences_fiscal_scope_unique');
            $table->dropConstrainedForeignId('financial_year_id');
            $table->unique(
                ['document_type', 'branch_id', 'period_format', 'reset_policy'],
                'document_sequences_scope_unique'
            );
        });
    }
};
