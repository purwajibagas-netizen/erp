<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_category_account_mappings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('category_id')->constrained('product_categories')->restrictOnDelete();
            $table->foreignId('inventory_account_id')->nullable()->constrained('chart_of_accounts')->restrictOnDelete();
            $table->foreignId('expense_account_id')->nullable()->constrained('chart_of_accounts')->restrictOnDelete();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->string('status', 20)->default('draft');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('activated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('activated_at', 6)->nullable();
            $table->timestamps(6);
            $table->unique(['category_id', 'effective_from'], 'pcam_category_effective_unique');
            $table->index(['category_id', 'status', 'effective_from', 'effective_to'], 'pcam_category_status_dates_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_category_account_mappings');
    }
};
