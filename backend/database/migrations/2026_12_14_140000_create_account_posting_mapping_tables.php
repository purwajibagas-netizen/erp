<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_posting_mapping_versions', function (Blueprint $table): void {
            $table->id();
            $table->string('mapping_code', 64);
            $table->string('mapping_name', 160);
            $table->string('source_module', 40);
            $table->string('source_event_key', 120);
            $table->string('event_schema_version', 24);
            $table->string('effect_key', 120);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->unsignedInteger('version');
            $table->string('status', 20)->default('draft');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('activated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('activated_at', 6)->nullable();
            $table->timestamps(6);
            $table->unique(['mapping_code', 'version'], 'apm_code_version_unique');
            $table->index(['source_event_key', 'effect_key', 'status'], 'apm_event_effect_status_idx');
            $table->index(['effective_from', 'effective_to'], 'apm_effective_dates_idx');
        });

        Schema::create('account_posting_mapping_legs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('mapping_version_id')->constrained('account_posting_mapping_versions')->restrictOnDelete();
            $table->unsignedInteger('line_no');
            $table->string('side', 8);
            $table->foreignId('account_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->string('description', 500)->nullable();
            $table->timestamps(6);
            $table->unique(['mapping_version_id', 'line_no'], 'apm_legs_line_unique');
            $table->index(['account_id', 'side'], 'apm_legs_account_side_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_posting_mapping_legs');
        Schema::dropIfExists('account_posting_mapping_versions');
    }
};