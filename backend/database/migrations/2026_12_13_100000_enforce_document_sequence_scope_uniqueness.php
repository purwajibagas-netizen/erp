<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_sequences', function (Blueprint $table): void {
            // Normalize nullable scope components so the unique index also
            // protects global (NULL branch) and legacy (NULL FY) rows.
            $table->unsignedBigInteger('branch_scope_key')
                ->virtualAs('IFNULL(branch_id, 0)');
            $table->unsignedBigInteger('financial_year_scope_key')
                ->virtualAs('IFNULL(financial_year_id, 0)');

            $table->dropUnique('document_sequences_fiscal_scope_unique');
            $table->unique(
                [
                    'document_type',
                    'branch_scope_key',
                    'financial_year_scope_key',
                    'period_format',
                    'reset_policy',
                ],
                'document_sequences_effective_scope_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('document_sequences', function (Blueprint $table): void {
            $table->dropUnique('document_sequences_effective_scope_unique');
            $table->dropColumn(['financial_year_scope_key', 'branch_scope_key']);
            $table->unique(
                ['document_type', 'branch_id', 'financial_year_id', 'period_format', 'reset_policy'],
                'document_sequences_fiscal_scope_unique'
            );
        });
    }
};
