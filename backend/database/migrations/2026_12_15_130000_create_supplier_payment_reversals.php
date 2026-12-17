<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_payment_reversals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('supplier_payment_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->unique()->constrained('journal_entries')->restrictOnDelete();
            $table->date('reversal_date');
            $table->string('reason', 500);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['reversal_date', 'created_by']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_payment_reversals');
    }
};
