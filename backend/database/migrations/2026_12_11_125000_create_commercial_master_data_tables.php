<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_groups', function (Blueprint $table): void {
            $table->id(); $table->string('code', 50)->unique(); $table->string('name', 190); $table->boolean('is_active')->default(true); $table->timestamps();
        });
        Schema::create('supplier_groups', function (Blueprint $table): void {
            $table->id(); $table->string('code', 50)->unique(); $table->string('name', 190); $table->boolean('is_active')->default(true); $table->timestamps();
        });
        Schema::create('customers', function (Blueprint $table): void {
            $table->id(); $table->string('code', 50)->unique(); $table->string('name', 190);
            $table->foreignId('customer_group_id')->constrained()->restrictOnDelete();
            $table->string('tax_number', 100)->nullable(); $table->string('billing_address', 190)->nullable(); $table->string('shipping_address', 190)->nullable();
            $table->string('email', 190)->nullable()->unique(); $table->string('phone', 40)->nullable();
            $table->decimal('credit_limit', 20, 4)->default(0); $table->string('payment_terms_days', 190)->default('0');
            $table->boolean('is_active')->default(true); $table->timestamps();
        });
        Schema::create('suppliers', function (Blueprint $table): void {
            $table->id(); $table->string('code', 50)->unique(); $table->string('name', 190);
            $table->foreignId('supplier_group_id')->constrained()->restrictOnDelete();
            $table->string('tax_number', 100)->nullable(); $table->text('address')->nullable();
            $table->string('email', 190)->nullable()->unique(); $table->string('phone', 40)->nullable();
            $table->string('payment_terms_days', 190)->default('0'); $table->boolean('is_active')->default(true); $table->timestamps();
        });
        Schema::create('supplier_products', function (Blueprint $table): void {
            $table->id(); $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('supplier_sku', 190); $table->decimal('last_price', 20, 4)->default(0);
            $table->unsignedInteger('lead_time_days')->default(0); $table->decimal('min_order_qty', 20, 6)->default(0);
            $table->boolean('is_preferred')->default(false); $table->timestamps();
            $table->unique(['supplier_id', 'product_id']); $table->index(['product_id', 'supplier_id']);
        });
        Schema::create('customer_price_lists', function (Blueprint $table): void {
            $table->id(); $table->string('code', 50)->unique(); $table->string('name', 190);
            $table->foreignId('currency_id')->constrained()->restrictOnDelete();
            $table->date('valid_from'); $table->date('valid_until'); $table->boolean('is_active')->default(true); $table->timestamps();
            $table->index(['is_active', 'valid_from', 'valid_until']);
        });
        Schema::create('customer_price_list_items', function (Blueprint $table): void {
            $table->id(); $table->foreignId('price_list_id')->constrained('customer_price_lists')->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->decimal('min_qty', 20, 6)->nullable(); $table->decimal('unit_price', 20, 6)->nullable();
            $table->decimal('discount_rate', 10, 6)->nullable(); $table->timestamps();
            $table->index(['product_id', 'price_list_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_price_list_items');
        Schema::dropIfExists('customer_price_lists');
        Schema::dropIfExists('supplier_products');
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('supplier_groups');
        Schema::dropIfExists('customer_groups');
    }
};
