<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_sequences', function (Blueprint $table): void {
            $table->id();
            $table->string('document_type', 64);
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('prefix', 32);
            $table->string('period_format', 16)->default('year');
            $table->string('reset_policy', 16)->default('year');
            $table->unsignedBigInteger('next_number')->default(1);
            $table->unsignedTinyInteger('padding')->default(6);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(
                ['document_type', 'branch_id', 'period_format', 'reset_policy'],
                'document_sequences_scope_unique'
            );
            $table->index(['document_type', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_sequences');
    }
};
