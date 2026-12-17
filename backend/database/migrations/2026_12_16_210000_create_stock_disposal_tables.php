<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('stock_disposals', function(Blueprint $t): void {
   $t->id(); $t->string('document_no',40)->unique(); $t->foreignId('branch_id')->constrained()->restrictOnDelete(); $t->foreignId('warehouse_id')->constrained()->restrictOnDelete(); $t->date('disposal_date'); $t->string('status',24)->default('draft'); $t->text('notes')->nullable(); $t->foreignId('requested_by')->constrained('users')->restrictOnDelete(); $t->foreignId('submitted_by')->nullable()->constrained('users')->restrictOnDelete(); $t->timestamp('submitted_at')->nullable(); $t->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete(); $t->timestamp('approved_at')->nullable(); $t->foreignId('posted_by')->nullable()->constrained('users')->restrictOnDelete(); $t->timestamp('posted_at')->nullable(); $t->timestamps(); $t->index(['warehouse_id','status','disposal_date'],'stock_disposal_wh_status_date_idx');
  });
  Schema::create('stock_disposal_items', function(Blueprint $t): void {
   $t->id(); $t->foreignId('stock_disposal_id')->constrained('stock_disposals')->cascadeOnDelete(); $t->foreignId('stock_dimension_id')->constrained('stock_dimensions')->restrictOnDelete(); $t->decimal('disposal_quantity',20,6); $t->decimal('damaged_quantity_snapshot',20,6); $t->text('reason'); $t->json('evidence')->nullable(); $t->foreignId('inspected_by')->nullable()->constrained('users')->restrictOnDelete(); $t->timestamp('inspected_at')->nullable(); $t->string('inspection_outcome',32)->nullable(); $t->text('inspection_notes')->nullable(); $t->json('inspection_evidence')->nullable(); $t->timestamps(); $t->index(['stock_dimension_id','stock_disposal_id'],'stock_disposal_item_dimension_idx');
  });
  Schema::create('stock_disposal_events', function(Blueprint $t): void {
   $t->id(); $t->foreignId('stock_disposal_id')->constrained('stock_disposals')->restrictOnDelete(); $t->foreignId('stock_disposal_item_id')->nullable()->constrained('stock_disposal_items')->restrictOnDelete(); $t->string('event_type',32); $t->foreignId('actor_id')->constrained('users')->restrictOnDelete(); $t->json('metadata')->nullable(); $t->timestamp('occurred_at'); $t->index(['stock_disposal_id','occurred_at','id'],'stock_disposal_event_history_idx');
  });
 }
 public function down(): void { Schema::dropIfExists('stock_disposal_events'); Schema::dropIfExists('stock_disposal_items'); Schema::dropIfExists('stock_disposals'); }
};
