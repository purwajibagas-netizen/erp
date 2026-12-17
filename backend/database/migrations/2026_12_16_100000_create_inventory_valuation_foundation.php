<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            if (!Schema::hasColumn('products', 'valuation_method')) {
                $table->string('valuation_method', 8)->default('fifo')->after('tracking_type');
            }
            if (!Schema::hasIndex('products', 'prd_val_stock_idx')) {
                $table->index(['valuation_method', 'is_stock_item'], 'prd_val_stock_idx');
            }
        });

        Schema::table('goods_receipt_items', function (Blueprint $table): void {
            if (!Schema::hasColumn('goods_receipt_items', 'valuation_status')) {
                $table->string('valuation_status', 16)->default('pending')->after('qty_received');
            }
            if (!Schema::hasColumn('goods_receipt_items', 'valuation_resolved_qty')) {
                $table->decimal('valuation_resolved_qty', 20, 6)->default(0)->after('valuation_status');
            }
            if (!Schema::hasIndex('goods_receipt_items', 'gr_item_val_status_idx')) {
                $table->index(['valuation_status', 'goods_receipt_id'], 'gr_item_val_status_idx');
            }
        });

        // MySQL DDL is not transactional: recover only an empty table left by an interrupted prior attempt.
        if (Schema::hasTable('inventory_receipt_cost_resolutions')) {
            if (DB::table('inventory_receipt_cost_resolutions')->exists()) {
                throw new RuntimeException('Cannot resume inventory valuation migration: partial receipt cost table contains data.');
            }
            Schema::drop('inventory_receipt_cost_resolutions');
        }

        Schema::create('inventory_receipt_cost_resolutions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('goods_receipt_item_id')->constrained(indexName: 'irc_gr_item_fk')->restrictOnDelete();
            $table->foreignId('purchase_invoice_item_id')->constrained(indexName: 'irc_pi_item_fk')->restrictOnDelete();
            $table->foreignId('currency_id')->constrained('currencies', indexName: 'irc_currency_fk')->restrictOnDelete();
            $table->decimal('exchange_rate_snapshot', 20, 8);
            $table->decimal('resolved_quantity', 20, 6);
            $table->decimal('source_goods_amount', 20, 4);
            $table->decimal('source_discount_amount', 20, 4)->default(0);
            $table->decimal('source_tax_amount', 20, 4)->default(0);
            $table->decimal('source_recoverable_tax_amount', 20, 4)->default(0);
            $table->decimal('source_nonrecoverable_tax_amount', 20, 4)->default(0);
            $table->decimal('source_landed_cost_amount', 20, 4)->default(0);
            $table->decimal('base_goods_amount', 20, 4);
            $table->decimal('base_discount_amount', 20, 4)->default(0);
            $table->decimal('base_recoverable_tax_amount', 20, 4)->default(0);
            $table->decimal('base_nonrecoverable_tax_amount', 20, 4)->default(0);
            $table->decimal('base_landed_cost_amount', 20, 4)->default(0);
            $table->decimal('base_total_cost', 20, 4);
            $table->string('allocation_basis', 32)->default('matched_quantity');
            $table->json('allocation_evidence')->nullable();
            $table->unsignedInteger('resolver_version');
            $table->foreignId('resolved_by')->constrained('users', indexName: 'irc_resolved_by_fk')->restrictOnDelete();
            $table->dateTime('resolved_at');
            $table->timestamps();
            $table->unique(['goods_receipt_item_id', 'purchase_invoice_item_id'], 'irc_invoice_line_uq');
            $table->index(['goods_receipt_item_id', 'resolved_at'], 'irc_source_date_idx');
        });

        Schema::create('inventory_cost_layers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('receipt_cost_resolution_id')->constrained('inventory_receipt_cost_resolutions')->restrictOnDelete();
            $table->foreignId('goods_receipt_item_id')->constrained(indexName: 'icl_gr_item_fk')->restrictOnDelete();
            $table->foreignId('stock_dimension_id')->constrained(indexName: 'icl_stock_dim_fk')->restrictOnDelete();
            $table->foreignId('product_id')->constrained(indexName: 'icl_product_fk')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained(indexName: 'icl_branch_fk')->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained(indexName: 'icl_warehouse_fk')->restrictOnDelete();
            $table->dateTime('layer_date');
            $table->decimal('received_quantity', 20, 6);
            $table->decimal('remaining_quantity', 20, 6);
            $table->decimal('unit_cost_base', 20, 8);
            $table->decimal('original_total_cost_base', 20, 4);
            $table->string('status', 16)->default('open');
            $table->timestamps();
            $table->unique(['receipt_cost_resolution_id', 'stock_dimension_id'], 'icl_res_dim_uq');
            $table->index(['product_id', 'branch_id', 'warehouse_id', 'status', 'layer_date', 'id'], 'icl_fifo_idx');
            $table->index(['stock_dimension_id', 'status'], 'icl_dim_status_idx');
        });

        Schema::create('inventory_cost_layer_movements', function (Blueprint $table): void {
            $table->id();
            $table->uuid('event_id')->unique();
            $table->foreignId('cost_layer_id')->constrained('inventory_cost_layers', indexName: 'iclm_layer_fk')->restrictOnDelete();
            $table->foreignId('stock_ledger_id')->nullable()->constrained('stock_ledger', indexName: 'iclm_ledger_fk')->restrictOnDelete();
            $table->string('movement_type', 32);
            $table->decimal('quantity_in', 20, 6)->default(0);
            $table->decimal('quantity_out', 20, 6)->default(0);
            $table->decimal('unit_cost_base', 20, 8);
            $table->decimal('total_cost_base', 20, 4);
            $table->string('source_type', 40);
            $table->unsignedBigInteger('source_id')->nullable();
            $table->unsignedBigInteger('source_line_id')->nullable();
            $table->foreignId('created_by')->constrained('users', indexName: 'iclm_created_by_fk')->restrictOnDelete();
            $table->dateTime('occurred_at');
            $table->timestamps();
            $table->index(['cost_layer_id', 'occurred_at', 'id'], 'iclm_history_idx');
            $table->index(['source_type', 'source_id', 'source_line_id'], 'iclm_source_idx');
        });

        Schema::create('inventory_cost_consumptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stock_ledger_id')->constrained('stock_ledger', indexName: 'icc_ledger_fk')->restrictOnDelete();
            $table->foreignId('cost_layer_id')->constrained('inventory_cost_layers', indexName: 'icc_layer_fk')->restrictOnDelete();
            $table->decimal('consumed_quantity', 20, 6);
            $table->decimal('unit_cost_base', 20, 8);
            $table->decimal('total_cost_base', 20, 4);
            $table->timestamps();
            $table->unique(['stock_ledger_id', 'cost_layer_id'], 'ic_cons_ledger_layer_uq');
            $table->index(['cost_layer_id', 'stock_ledger_id'], 'ic_cons_layer_ledger_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_cost_consumptions');
        Schema::dropIfExists('inventory_cost_layer_movements');
        Schema::dropIfExists('inventory_cost_layers');
        Schema::dropIfExists('inventory_receipt_cost_resolutions');

        Schema::table('goods_receipt_items', function (Blueprint $table): void {
            $table->dropIndex('gr_item_val_status_idx');
            $table->dropColumn(['valuation_status', 'valuation_resolved_qty']);
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->dropIndex('prd_val_stock_idx');
            $table->dropColumn('valuation_method');
        });
    }
};
