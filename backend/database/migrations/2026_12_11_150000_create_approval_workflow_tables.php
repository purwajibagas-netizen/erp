<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workflow_definitions', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 80)->unique();
            $table->string('name', 150);
            $table->string('document_type', 100)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('workflow_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workflow_definition_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version_no');
            $table->string('status', 20)->default('draft');
            $table->boolean('prevent_self_approval')->default(true);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['workflow_definition_id', 'version_no'], 'workflow_definition_version_unique');
        });

        Schema::create('workflow_steps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workflow_version_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('step_no');
            $table->string('name', 120);
            $table->string('approval_mode', 16)->default('serial');
            $table->string('approver_type', 16);
            $table->foreignId('approver_role_id')->nullable()->constrained('roles')->restrictOnDelete();
            $table->foreignId('approver_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('currency_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('min_amount', 20, 4)->nullable();
            $table->decimal('max_amount', 20, 4)->nullable();
            $table->boolean('is_required')->default(true);
            $table->timestamps();
            $table->unique(['workflow_version_id', 'step_no'], 'workflow_version_step_unique');
            $table->index(['workflow_version_id', 'branch_id', 'currency_id']);
        });

        Schema::create('approval_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('document_type', 100);
            $table->string('document_id', 100);
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 20, 4);
            $table->foreignId('currency_id')->constrained()->restrictOnDelete();
            $table->foreignId('workflow_version_id')->constrained()->restrictOnDelete();
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->char('document_hash', 64);
            $table->string('status', 24)->default('pending_approval');
            $table->timestamp('submitted_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['document_type', 'document_id', 'status'], 'approval_document_status_idx');
            $table->index(['branch_id', 'status', 'submitted_at'], 'approval_branch_status_idx');
        });

        Schema::create('approval_request_steps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('approval_request_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('step_no');
            $table->string('step_name', 120);
            $table->string('approval_mode', 16);
            $table->foreignId('approver_user_id')->constrained('users')->restrictOnDelete();
            $table->string('approver_source_type', 16);
            $table->unsignedBigInteger('approver_source_id');
            $table->string('status', 20)->default('waiting');
            $table->timestamp('acted_at')->nullable();
            $table->timestamps();
            $table->unique(['approval_request_id', 'step_no', 'approver_user_id'], 'approval_step_assignee_unique');
            $table->index(['approver_user_id', 'status']);
            $table->index(['approval_request_id', 'step_no', 'status']);
        });

        Schema::create('approval_actions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('approval_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('approval_request_step_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 24);
            $table->text('comment')->nullable();
            $table->timestamp('acted_at');
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['approval_request_id', 'acted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_actions');
        Schema::dropIfExists('approval_request_steps');
        Schema::dropIfExists('approval_requests');
        Schema::dropIfExists('workflow_steps');
        Schema::dropIfExists('workflow_versions');
        Schema::dropIfExists('workflow_definitions');
    }
};
