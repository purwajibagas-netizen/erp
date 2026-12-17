<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL DDL is not transactional; clean only empty remnants from an interrupted migration.
        foreach (['supplier_credit_balance_movements','supplier_credit_balances','supplier_credit_return_reservations','supplier_credit_note_allocations','supplier_credit_note_returns','supplier_credit_notes'] as $partialTable) {
            if (Schema::hasTable($partialTable)) {
                if (DB::table($partialTable)->exists()) {
                    throw new RuntimeException('Cannot resume Supplier Credit Note migration: partial table contains data: '.$partialTable);
                }
                Schema::drop($partialTable);
            }
        }
        Schema::create('supplier_credit_notes', function (Blueprint $table): void {
            $table->id(); $table->string('document_no', 190)->unique();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_invoice_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->date('credit_date'); $table->string('status', 24)->default('draft');
            $table->string('origin_type', 24); $table->string('reason_code', 48)->nullable();
            $table->text('description')->nullable(); $table->json('evidence')->nullable();
            $table->decimal('amount', 20, 4); $table->decimal('standalone_amount',20,4)->default(0); $table->decimal('allocated_amount', 20, 4)->default(0);
            $table->decimal('credit_balance_amount', 20, 4)->default(0);
            $table->foreignId('journal_entry_id')->nullable()->unique()->constrained('journal_entries')->restrictOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable(); $table->timestamp('posted_at')->nullable();
            $table->timestamps(); $table->index(['supplier_id','currency_id','status'],'supplier_cn_supplier_currency_status_idx');
            $table->index(['branch_id','status','credit_date'],'supplier_cn_branch_status_date_idx');
        });
        Schema::create('supplier_credit_note_returns', function (Blueprint $table): void {
            $table->id(); $table->foreignId('supplier_credit_note_id')->constrained(indexName: 'scnr_note_fk')->restrictOnDelete();
            $table->foreignId('purchase_return_id')->constrained(indexName: 'scnr_return_fk')->restrictOnDelete();
            $table->decimal('credited_amount',20,4); $table->timestamps();
            $table->unique(['supplier_credit_note_id','purchase_return_id'],'supplier_cn_return_unique');
            $table->index('purchase_return_id');
        });
        Schema::create('supplier_credit_note_allocations', function (Blueprint $table): void {
            $table->id(); $table->foreignId('supplier_credit_note_id')->constrained(indexName: 'scna_note_fk')->restrictOnDelete();
            $table->foreignId('ap_open_item_id')->constrained('ap_open_items', indexName: 'scna_ap_item_fk')->restrictOnDelete();
            $table->decimal('allocated_amount',20,4); $table->timestamps();
            $table->unique(['supplier_credit_note_id','ap_open_item_id'],'supplier_cn_invoice_unique');
            $table->index('ap_open_item_id');
        });
        Schema::create('supplier_credit_return_reservations', function (Blueprint $table): void {
            $table->id(); $table->foreignId('supplier_credit_note_id')->constrained(indexName: 'scrr_note_fk')->restrictOnDelete();
            $table->foreignId('purchase_return_id')->constrained(indexName: 'scrr_return_fk')->restrictOnDelete();
            $table->decimal('reserved_amount',20,4); $table->string('status',20)->default('active');
            $table->timestamps(); $table->index(['purchase_return_id','status'],'supplier_cn_return_reservation_idx');
        });
        Schema::create('supplier_credit_balances', function (Blueprint $table): void {
            $table->id(); $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->decimal('balance_amount',20,4)->default(0); $table->timestamps();
            $table->unique(['supplier_id','currency_id'],'supplier_credit_balance_scope_unique');
        });
        Schema::create('supplier_credit_balance_movements', function (Blueprint $table): void {
            $table->id(); $table->uuid('event_id')->unique('scbm_event_uq');
            $table->foreignId('supplier_credit_balance_id')->constrained('supplier_credit_balances', indexName: 'scbm_balance_fk')->restrictOnDelete();
            $table->foreignId('supplier_credit_note_id')->constrained(indexName: 'scbm_note_fk')->restrictOnDelete();
            $table->decimal('amount_delta',20,4); $table->decimal('balance_after',20,4);
            $table->foreignId('created_by')->constrained('users', indexName: 'scbm_created_fk')->restrictOnDelete(); $table->timestamp('occurred_at'); $table->timestamps();
            $table->unique(['supplier_credit_note_id','supplier_credit_balance_id'],'supplier_credit_balance_note_unique');
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('supplier_credit_balance_movements'); Schema::dropIfExists('supplier_credit_balances'); Schema::dropIfExists('supplier_credit_return_reservations');
        Schema::dropIfExists('supplier_credit_note_allocations'); Schema::dropIfExists('supplier_credit_note_returns');
        Schema::dropIfExists('supplier_credit_notes');
    }
};
