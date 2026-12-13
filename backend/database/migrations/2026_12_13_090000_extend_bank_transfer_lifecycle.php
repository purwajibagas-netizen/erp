<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bank_transfers', function (Blueprint $table): void {
            $table->foreignId('approval_request_id')->nullable()
                ->after('status')->constrained('approval_requests')->restrictOnDelete();
            $table->foreignId('journal_entry_id')->nullable()
                ->after('approval_request_id')->constrained('journal_entries')->restrictOnDelete();
            $table->foreignId('reversal_journal_entry_id')->nullable()
                ->after('journal_entry_id')->constrained('journal_entries')->restrictOnDelete();
            $table->string('external_bank_reference', 120)->nullable()->after('reversal_journal_entry_id');
            $table->dateTime('posted_at')->nullable()->after('external_bank_reference');
            $table->dateTime('settlement_confirmed_at')->nullable()->after('posted_at');
            $table->foreignId('settlement_confirmed_by')->nullable()
                ->after('settlement_confirmed_at')->constrained('users')->restrictOnDelete();
            $table->dateTime('reversed_at')->nullable()->after('settlement_confirmed_by');
            $table->foreignId('reversed_by')->nullable()
                ->after('reversed_at')->constrained('users')->restrictOnDelete();
            $table->string('reversal_reason', 500)->nullable()->after('reversed_by');
            $table->unique(
                ['from_account_id', 'external_bank_reference'],
                'bank_transfer_external_reference_unique'
            );
            $table->index(['approval_request_id', 'status'], 'bank_transfer_approval_status_idx');
            $table->index(['journal_entry_id', 'status'], 'bank_transfer_journal_status_idx');
        });

        Schema::create('approval_request_branch_scopes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('approval_request_id')->constrained('approval_requests')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['approval_request_id', 'branch_id'], 'approval_request_branch_scope_unique');
            $table->index(['branch_id', 'approval_request_id'], 'approval_branch_scope_lookup_idx');
        });

        Schema::create('bank_transfer_account_mappings', function (Blueprint $table): void {
            $table->id();
            $table->string('mapping_key', 64)->unique();
            $table->foreignId('account_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_transfer_account_mappings');
        Schema::dropIfExists('approval_request_branch_scopes');

        Schema::table('bank_transfers', function (Blueprint $table): void {
            $table->dropIndex('bank_transfer_journal_status_idx');
            $table->dropIndex('bank_transfer_approval_status_idx');
            $table->dropUnique('bank_transfer_external_reference_unique');
            $table->dropConstrainedForeignId('reversed_by');
            $table->dropColumn('reversal_reason');
            $table->dropColumn('reversed_at');
            $table->dropConstrainedForeignId('settlement_confirmed_by');
            $table->dropColumn('settlement_confirmed_at');
            $table->dropColumn('posted_at');
            $table->dropColumn('external_bank_reference');
            $table->dropConstrainedForeignId('reversal_journal_entry_id');
            $table->dropConstrainedForeignId('journal_entry_id');
            $table->dropConstrainedForeignId('approval_request_id');
        });
    }
};
