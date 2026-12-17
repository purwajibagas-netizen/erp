<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_reconciliation_audit_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bank_statement_import_id')->constrained('bank_statement_imports', 'id', 'bank_recon_audit_batch_fk')->restrictOnDelete();
            $table->foreignId('bank_statement_line_id')->nullable()->constrained('bank_statement_lines', 'id', 'bank_recon_audit_line_fk')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users', 'id', 'bank_recon_audit_actor_fk')->restrictOnDelete();
            $table->string('event_type', 60);
            $table->string('entity_type', 60);
            $table->unsignedBigInteger('entity_id');
            $table->json('details')->nullable();
            $table->dateTime('occurred_at');
            $table->timestamps();
            $table->index(['bank_statement_import_id', 'occurred_at'], 'bank_recon_audit_batch_time_idx');
            $table->index(['entity_type', 'entity_id'], 'bank_recon_audit_entity_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_reconciliation_audit_events');
    }
};
