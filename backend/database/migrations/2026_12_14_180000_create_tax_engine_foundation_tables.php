<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_types', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 120);
            $table->string('category', 24); // VAT, WITHHOLDING, OTHER
            $table->boolean('is_withholding')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['category', 'is_active']);
        });

        Schema::create('tax_codes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tax_type_id')->constrained('tax_types')->restrictOnDelete();
            $table->string('code', 48)->unique();
            $table->string('name', 160);
            $table->string('calculation_method', 24)->default('percentage');
            $table->string('application_scope', 24)->default('purchase_line'); // purchase_line, purchase_document, payment
            $table->string('price_mode', 24)->default('exclusive'); // exclusive, inclusive
            $table->string('recoverability', 24)->default('not_applicable'); // recoverable, non_recoverable, not_applicable
            $table->boolean('is_active')->default(true);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->timestamps();
            $table->index(['tax_type_id', 'is_active', 'effective_from'], 'tax_codes_type_active_effective_idx');
        });

        Schema::create('tax_rates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tax_code_id')->constrained('tax_codes')->restrictOnDelete();
            $table->decimal('rate', 12, 6);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->string('source_reference', 500)->nullable();
            $table->timestamps();
            $table->index(['tax_code_id', 'effective_from', 'effective_to'], 'tax_rates_effective_idx');
        });

        Schema::create('purchase_invoice_item_taxes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_invoice_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('tax_code_id')->nullable()->constrained('tax_codes')->nullOnDelete();
            $table->string('tax_code_snapshot', 48);
            $table->string('tax_name_snapshot', 160);
            $table->string('tax_type_snapshot', 32);
            $table->decimal('tax_rate_snapshot', 12, 6);
            $table->decimal('taxable_base', 20, 4);
            $table->decimal('tax_amount', 20, 4);
            $table->string('recoverability_snapshot', 24);
            $table->string('application_scope_snapshot', 24);
            $table->json('calculation_snapshot')->nullable();
            $table->timestamps();
            $table->index(['purchase_invoice_item_id', 'tax_type_snapshot'], 'purchase_invoice_item_tax_type_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_invoice_item_taxes');
        Schema::dropIfExists('tax_rates');
        Schema::dropIfExists('tax_codes');
        Schema::dropIfExists('tax_types');
    }
};
