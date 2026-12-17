<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('supplier_quotations')) {
            Schema::create('supplier_quotations', function (Blueprint $table): void {
                $table->id();
                $table->string('document_no', 40)->unique();
                $table->foreignId('rfq_id')->constrained('rfqs')->restrictOnDelete();
                $table->foreignId('rfq_supplier_id')->constrained('rfq_suppliers')->restrictOnDelete();
                $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
                $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
                $table->decimal('exchange_rate', 20, 8)->default(1);
                $table->date('quotation_date');
                $table->date('valid_until')->nullable();
                $table->unsignedInteger('lead_time_days')->nullable();
                $table->string('supplier_reference', 100)->nullable();
                $table->string('status', 24)->default('draft');
                $table->decimal('subtotal', 20, 4)->default(0);
                $table->decimal('base_subtotal', 20, 4)->default(0);
                $table->text('notes')->nullable();
                $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
                $table->dateTime('submitted_at')->nullable();
                $table->timestamps();
                $table->unique(['rfq_id', 'supplier_id']);
                $table->index(['supplier_id', 'status', 'quotation_date']);
            });
        }

        if (! Schema::hasTable('supplier_quotation_items')) {
            Schema::create('supplier_quotation_items', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('supplier_quotation_id')->constrained('supplier_quotations')->cascadeOnDelete();
                $table->foreignId('rfq_item_id')->constrained('rfq_items')->restrictOnDelete();
                $table->unsignedInteger('line_no');
                $table->decimal('qty', 20, 6);
                $table->decimal('unit_price', 20, 4);
                $table->decimal('line_total', 20, 4);
                $table->decimal('base_unit_price', 20, 4);
                $table->decimal('base_line_total', 20, 4);
                $table->string('notes', 500)->nullable();
                $table->timestamps();
            });
        }

        // MySQL may leave the table in place if adding an index fails; retry missing indexes safely.
        $existingIndexes = Schema::getIndexListing('supplier_quotation_items');

        if (! in_array('sq_items_quote_rfq_uq', $existingIndexes, true)) {
            Schema::table('supplier_quotation_items', function (Blueprint $table): void {
                $table->unique(['supplier_quotation_id', 'rfq_item_id'], 'sq_items_quote_rfq_uq');
            });
        }

        if (! in_array('sq_items_quote_line_idx', $existingIndexes, true)) {
            Schema::table('supplier_quotation_items', function (Blueprint $table): void {
                $table->index(['supplier_quotation_id', 'line_no'], 'sq_items_quote_line_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_quotation_items');
        Schema::dropIfExists('supplier_quotations');
    }
};
