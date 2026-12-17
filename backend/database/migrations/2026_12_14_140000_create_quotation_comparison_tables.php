<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('quotation_comparisons')) {
            Schema::create('quotation_comparisons', function (Blueprint $table): void {
                $table->id();
                $table->string('document_no', 60)->unique();
                $table->foreignId('rfq_id')->unique()->constrained('rfqs')->restrictOnDelete();
                $table->string('status', 24)->default('draft');
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
                $table->dateTime('awarded_at')->nullable();
                $table->foreignId('awarded_by')->nullable()->constrained('users')->restrictOnDelete();
                $table->timestamps();
                $table->index(['status', 'created_at']);
            });
        }

        if (! Schema::hasTable('quotation_comparison_lines')) {
            Schema::create('quotation_comparison_lines', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('quotation_comparison_id')->constrained('quotation_comparisons')->cascadeOnDelete();
                $table->foreignId('rfq_item_id')->constrained('rfq_items')->restrictOnDelete();
                $table->unsignedInteger('line_no');
                $table->foreignId('awarded_quotation_item_id')->nullable()->constrained('supplier_quotation_items')->restrictOnDelete();
                $table->timestamps();
                $table->unique(['quotation_comparison_id', 'rfq_item_id'], 'quotation_comparison_rfq_line_unique');
                $table->unique(['quotation_comparison_id', 'line_no'], 'qc_line_number_unique');
            });
        }

        if (! Schema::hasTable('quotation_comparison_offers')) {
            Schema::create('quotation_comparison_offers', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('quotation_comparison_line_id')->constrained('quotation_comparison_lines')->cascadeOnDelete();
                $table->foreignId('supplier_quotation_item_id')->constrained('supplier_quotation_items')->restrictOnDelete();
                $table->foreignId('supplier_quotation_id')->constrained('supplier_quotations')->restrictOnDelete();
                $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
                $table->string('currency_code', 3);
                $table->decimal('exchange_rate', 20, 8);
                $table->decimal('unit_price', 20, 4);
                $table->decimal('line_total', 20, 4);
                $table->decimal('base_unit_price', 20, 4);
                $table->decimal('base_line_total', 20, 4);
                $table->unsignedInteger('lead_time_days')->nullable();
                $table->date('valid_until')->nullable();
                $table->timestamps();
                $table->unique(['quotation_comparison_line_id', 'supplier_quotation_item_id'], 'quotation_comparison_offer_unique');
                $table->index(['supplier_id', 'base_line_total']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_comparison_offers');
        Schema::dropIfExists('quotation_comparison_lines');
        Schema::dropIfExists('quotation_comparisons');
    }
};
