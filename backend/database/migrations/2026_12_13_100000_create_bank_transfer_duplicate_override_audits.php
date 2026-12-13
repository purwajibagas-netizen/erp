<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_transfer_duplicate_override_audits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bank_transfer_id')->constrained('bank_transfers')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->json('duplicate_transfer_ids');
            $table->json('matched_criteria');
            $table->string('reason', 500);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['bank_transfer_id', 'created_at'], 'bank_transfer_duplicate_audit_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_transfer_duplicate_override_audits');
    }
};
