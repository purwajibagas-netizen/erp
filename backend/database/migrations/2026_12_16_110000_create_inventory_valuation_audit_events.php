<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_valuation_audit_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_invoice_id')->constrained('purchase_invoices')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('event_type', 48);
            $table->unsignedInteger('resolved_allocations')->default(0);
            $table->json('pending_allocations')->nullable();
            $table->dateTime('occurred_at');
            $table->index(['purchase_invoice_id', 'occurred_at'], 'inv_val_audit_invoice_time_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_valuation_audit_events');
    }
};