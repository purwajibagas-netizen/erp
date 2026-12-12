<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouse_locations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->string('code', 64);
            $table->string('name', 150);
            $table->string('location_type', 32)->default('storage');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['warehouse_id', 'code'], 'warehouse_location_code_unique');
            $table->index(['warehouse_id', 'is_active'], 'warehouse_location_active_idx');
        });

        Schema::create('batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->string('batch_no', 190)->nullable();
            $table->date('manufacture_date')->nullable();
            $table->date('expiry_date')->nullable();
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->restrictOnDelete();
            $table->string('status', 30)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['product_id', 'batch_no'], 'batch_product_number_unique');
            $table->index(['product_id', 'expiry_date'], 'batch_product_expiry_idx');
        });

        Schema::create('stock_dimensions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('warehouse_locations')->restrictOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained('batches')->restrictOnDelete();
            $table->char('canonical_key', 64);
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique('canonical_key', 'stock_dimensions_canonical_key_unique');
            $table->index(['branch_id', 'warehouse_id', 'product_id'], 'stock_dimensions_scope_product_idx');
            $table->index(['product_id', 'batch_id'], 'stock_dimensions_batch_idx');
        });

        Schema::create('serial_numbers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->string('serial_no', 100)->nullable();
            $table->foreignId('batch_id')->nullable()->constrained('batches')->restrictOnDelete();
            $table->string('status', 30)->nullable();
            $table->foreignId('current_stock_dimension_id')->nullable()->constrained('stock_dimensions')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['product_id', 'serial_no'], 'serial_product_number_unique');
            $table->index(['product_id', 'status'], 'serial_product_status_idx');
        });

        Schema::table('stock_dimensions', function (Blueprint $table): void {
            $table->foreignId('serial_id')->nullable()->after('batch_id')->constrained('serial_numbers')->restrictOnDelete();
        });

        Schema::table('stock_balances', function (Blueprint $table): void {
            $table->foreignId('stock_dimension_id')->nullable()->after('id')->constrained('stock_dimensions')->restrictOnDelete();
            $table->decimal('qty_quarantine', 20, 6)->default(0)->after('reserved_quantity');
            $table->decimal('qty_damaged', 20, 6)->default(0)->after('qty_quarantine');
        });

        Schema::table('stock_ledger', function (Blueprint $table): void {
            $table->foreignId('branch_id')->nullable()->after('id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('stock_dimension_id')->nullable()->after('branch_id')->constrained('stock_dimensions')->restrictOnDelete();
            $table->uuid('transaction_uuid')->nullable()->after('event_id');
            $table->decimal('qty_in', 20, 6)->default(0)->after('quantity_delta');
            $table->decimal('qty_out', 20, 6)->default(0)->after('qty_in');
            $table->decimal('unit_cost', 20, 6)->nullable()->after('qty_out');
            $table->decimal('total_cost', 20, 4)->nullable()->after('unit_cost');
            $table->unsignedBigInteger('source_id')->nullable()->after('source_type');
            $table->unsignedBigInteger('source_line_id')->nullable()->after('source_id');
            $table->dateTime('transaction_date')->nullable()->after('occurred_at');
            $table->dateTime('posted_at')->nullable()->after('transaction_date');
        });

        Schema::table('delivery_order_items', function (Blueprint $table): void {
            $table->foreignId('stock_reservation_id')->nullable()->after('sales_order_item_id')->constrained('stock_reservations');
        });
        Schema::table('stock_transfer_lines', function (Blueprint $table): void {
            $table->foreignId('batch_id')->nullable()->after('product_id')->constrained('batches');
            $table->foreignId('serial_id')->nullable()->after('batch_id')->constrained('serial_numbers');
        });

        Schema::create('goods_receipt_item_serials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('goods_receipt_item_id')->constrained('goods_receipt_items')->cascadeOnDelete();
            $table->foreignId('serial_id')->constrained('serial_numbers');
            $table->foreignId('stock_dimension_id')->constrained('stock_dimensions');
            $table->timestamps();
            $table->unique(['goods_receipt_item_id', 'serial_id'], 'goods_receipt_item_serial_unique');
            $table->index('stock_dimension_id', 'goods_receipt_item_serial_dimension_idx');
        });

        Schema::table('goods_receipt_items', function (Blueprint $table): void {
            $table->foreignId('batch_id')->nullable()->after('product_id')->constrained('batches');
            $table->foreignId('serial_id')->nullable()->after('batch_id')->constrained('serial_numbers');
            $table->foreignId('stock_dimension_id')->nullable()->after('batch_id')->constrained('stock_dimensions');
            $table->index(['batch_id', 'serial_id', 'stock_dimension_id'], 'goods_receipt_items_stock_dimension_idx');
        });

        Schema::table('stock_reservations', function (Blueprint $table): void {
            $table->foreignId('stock_dimension_id')->nullable()->after('stock_balance_id')->constrained('stock_dimensions')->restrictOnDelete();
        });

        $dimensionFor = static function (array $dimensions): int {
            $canonical = [
                'branch_id' => (int) $dimensions['branch_id'],
                'warehouse_id' => (int) $dimensions['warehouse_id'],
                'product_id' => (int) $dimensions['product_id'],
                'variant_id' => $dimensions['variant_id'] === null ? '__NULL__' : (int) $dimensions['variant_id'],
                'location_id' => $dimensions['location_id'] === null ? '__NULL__' : (int) $dimensions['location_id'],
                'batch_id' => $dimensions['batch_id'] === null ? '__NULL__' : (int) $dimensions['batch_id'],
                'serial_id' => $dimensions['serial_id'] === null ? '__NULL__' : (int) $dimensions['serial_id'],
            ];
            $key = hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR));
            $now = now();

            DB::table('stock_dimensions')->insertOrIgnore([
                'branch_id' => $canonical['branch_id'],
                'warehouse_id' => $canonical['warehouse_id'],
                'product_id' => $canonical['product_id'],
                'variant_id' => $dimensions['variant_id'],
                'location_id' => $dimensions['location_id'],
                'batch_id' => $dimensions['batch_id'],
                'serial_id' => null,
                'canonical_key' => $key,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return (int) DB::table('stock_dimensions')->where('canonical_key', $key)->value('id');
        };

        DB::table('stock_balances as sb')
            ->join('warehouses as w', 'w.id', '=', 'sb.warehouse_id')
            ->select('sb.id', 'sb.warehouse_id', 'sb.product_id', 'sb.variant_id', 'w.branch_id')
            ->orderBy('sb.id')
            ->chunkById(500, function ($rows) use ($dimensionFor): void {
                foreach ($rows as $row) {
                    $dimensionId = $dimensionFor([
                        'branch_id' => $row->branch_id,
                        'warehouse_id' => $row->warehouse_id,
                        'product_id' => $row->product_id,
                        'variant_id' => $row->variant_id,
                        'location_id' => null,
                        'batch_id' => null,
                        'serial_id' => null,
                    ]);
                    DB::table('stock_balances')->where('id', $row->id)->update(['stock_dimension_id' => $dimensionId]);
                }
            }, 'sb.id', 'id');

        DB::table('stock_ledger as sl')
            ->join('warehouses as w', 'w.id', '=', 'sl.warehouse_id')
            ->select('sl.id', 'sl.event_id', 'sl.warehouse_id', 'sl.product_id', 'sl.variant_id', 'sl.quantity_delta', 'sl.occurred_at', 'w.branch_id')
            ->orderBy('sl.id')
            ->chunkById(500, function ($rows) use ($dimensionFor): void {
                foreach ($rows as $row) {
                    $dimensionId = $dimensionFor([
                        'branch_id' => $row->branch_id,
                        'warehouse_id' => $row->warehouse_id,
                        'product_id' => $row->product_id,
                        'variant_id' => $row->variant_id,
                        'location_id' => null,
                        'batch_id' => null,
                        'serial_id' => null,
                    ]);
                    DB::table('stock_ledger')->where('id', $row->id)->update([
                        'branch_id' => $row->branch_id,
                        'stock_dimension_id' => $dimensionId,
                        'transaction_uuid' => $row->event_id,
                        'qty_in' => DB::raw('CASE WHEN quantity_delta > 0 THEN quantity_delta ELSE 0 END'),
                        'qty_out' => DB::raw('CASE WHEN quantity_delta < 0 THEN ABS(quantity_delta) ELSE 0 END'),
                        'transaction_date' => $row->occurred_at,
                        'posted_at' => $row->occurred_at,
                    ]);
                }
            }, 'sl.id', 'id');

        DB::table('stock_reservations as sr')
            ->join('stock_balances as sb', 'sb.id', '=', 'sr.stock_balance_id')
            ->whereNull('sr.stock_dimension_id')
            ->select('sr.id', 'sb.stock_dimension_id')
            ->orderBy('sr.id')
            ->chunkById(500, function ($rows): void {
                foreach ($rows as $row) {
                    DB::table('stock_reservations')->where('id', $row->id)->update([
                        'stock_dimension_id' => $row->stock_dimension_id,
                    ]);
                }
            }, 'sr.id', 'id');

        // SQLite is used by the fast feature-test suite and does not support
        // MariaDB's MODIFY syntax. The MariaDB production schema enforces these
        // NOT NULL constraints after the backfill; all application writes also
        // populate the dimension identifiers explicitly.
        if (DB::connection()->getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE stock_balances MODIFY stock_dimension_id BIGINT UNSIGNED NOT NULL');
            DB::statement('ALTER TABLE stock_ledger MODIFY branch_id BIGINT UNSIGNED NOT NULL, MODIFY stock_dimension_id BIGINT UNSIGNED NOT NULL, MODIFY transaction_uuid CHAR(36) NOT NULL');
            DB::statement('ALTER TABLE stock_reservations MODIFY stock_dimension_id BIGINT UNSIGNED NOT NULL');
        }

        // The old composite unique index is also the supporting InnoDB
        // index for the warehouse_id foreign key. Add a dedicated leading
        // warehouse_id index before dropping that composite uniqueness rule.
        Schema::table('stock_balances', function (Blueprint $table): void {
            $table->index('warehouse_id', 'stock_balance_warehouse_id_idx');
        });
        Schema::table('stock_balances', function (Blueprint $table): void {
            $table->dropUnique('stock_balance_dimension_unique');
            $table->unique('stock_dimension_id', 'stock_balances_dimension_unique');
            $table->index(['stock_dimension_id', 'on_hand'], 'stock_balance_dimension_quantity_idx');
        });

        Schema::table('stock_ledger', function (Blueprint $table): void {
            $table->unique('transaction_uuid', 'stock_ledger_transaction_uuid_unique');
            $table->index(['branch_id', 'transaction_date'], 'stock_ledger_branch_date_idx');
            $table->index(['stock_dimension_id', 'transaction_date'], 'stock_ledger_dimension_date_idx');
            $table->index(['source_type', 'source_id', 'source_line_id'], 'stock_ledger_source_document_idx');
        });

        Schema::table('stock_reservations', function (Blueprint $table): void {
            $table->dropUnique('stock_reservation_source_dimension_unique');
            $table->unique(['source_type', 'source_line_id', 'stock_dimension_id'], 'stock_reservation_source_stock_dimension_unique');
            $table->index(['stock_dimension_id', 'status'], 'stock_reservation_dimension_status_idx');
        });
    }

    public function down(): void
    {
        Schema::table('stock_transfer_lines', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('serial_id');
            $table->dropConstrainedForeignId('batch_id');
        });
        Schema::table('delivery_order_items', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('stock_reservation_id');
        });

        Schema::dropIfExists('goods_receipt_item_serials');
        Schema::table('goods_receipt_items', function (Blueprint $table): void {
            $table->dropIndex('goods_receipt_items_stock_dimension_idx');
            $table->dropConstrainedForeignId('stock_dimension_id');
            $table->dropConstrainedForeignId('serial_id');
            $table->dropConstrainedForeignId('batch_id');
        });

        Schema::table('stock_reservations', function (Blueprint $table): void {
            $table->dropUnique('stock_reservation_source_stock_dimension_unique');
            $table->index('stock_dimension_id', 'stock_reservations_dimension_id_idx');
            $table->dropIndex('stock_reservation_dimension_status_idx');
        });
        if (DB::connection()->getDriverName() === 'sqlite') {
            Schema::table('stock_reservations', function (Blueprint $table): void {
                $table->dropIndex('stock_reservations_dimension_id_idx');
                $table->dropForeign(['stock_dimension_id']);
            });
        } else {
            Schema::table('stock_reservations', function (Blueprint $table): void {
                $table->dropForeign(['stock_dimension_id']);
                $table->dropIndex('stock_reservations_dimension_id_idx');
            });
        }
        Schema::table('stock_reservations', function (Blueprint $table): void {
            $table->dropColumn('stock_dimension_id');
            $table->unique(['source_type', 'source_line_id', 'warehouse_id', 'product_id', 'variant_key'], 'stock_reservation_source_dimension_unique');
        });

        Schema::table('stock_ledger', function (Blueprint $table): void {
            $table->dropUnique('stock_ledger_transaction_uuid_unique');
            $table->dropIndex('stock_ledger_source_document_idx');
            $table->index('branch_id', 'stock_ledger_branch_id_idx');
            $table->index('stock_dimension_id', 'stock_ledger_dimension_id_idx');
            $table->dropIndex('stock_ledger_branch_date_idx');
            $table->dropIndex('stock_ledger_dimension_date_idx');
        });
        if (DB::connection()->getDriverName() === 'sqlite') {
            Schema::table('stock_ledger', function (Blueprint $table): void {
                $table->dropIndex('stock_ledger_branch_id_idx');
                $table->dropIndex('stock_ledger_dimension_id_idx');
                $table->dropForeign(['stock_dimension_id']);
                $table->dropForeign(['branch_id']);
            });
        } else {
            Schema::table('stock_ledger', function (Blueprint $table): void {
                $table->dropForeign(['stock_dimension_id']);
                $table->dropForeign(['branch_id']);
                $table->dropIndex('stock_ledger_branch_id_idx');
                $table->dropIndex('stock_ledger_dimension_id_idx');
            });
        }
        Schema::table('stock_ledger', function (Blueprint $table): void {
            $table->dropColumn(['stock_dimension_id', 'branch_id']);
            $table->dropColumn(['transaction_uuid', 'qty_in', 'qty_out', 'unit_cost', 'total_cost', 'source_id', 'source_line_id', 'transaction_date', 'posted_at']);
        });

        Schema::table('stock_balances', function (Blueprint $table): void {
            $table->dropUnique('stock_balances_dimension_unique');
            $table->index('stock_dimension_id', 'stock_balance_dimension_id_idx');
            $table->dropIndex('stock_balance_dimension_quantity_idx');
            $table->unique(['warehouse_id', 'product_id', 'variant_key'], 'stock_balance_dimension_unique');
            $table->dropIndex('stock_balance_warehouse_id_idx');
        });
        if (DB::connection()->getDriverName() === 'sqlite') {
            Schema::table('stock_balances', function (Blueprint $table): void {
                $table->dropIndex('stock_balance_dimension_id_idx');
                $table->dropForeign(['stock_dimension_id']);
            });
        } else {
            Schema::table('stock_balances', function (Blueprint $table): void {
                $table->dropForeign(['stock_dimension_id']);
                $table->dropIndex('stock_balance_dimension_id_idx');
            });
        }
        Schema::table('stock_balances', function (Blueprint $table): void {
            $table->dropColumn('stock_dimension_id');
            $table->dropColumn(['qty_quarantine', 'qty_damaged']);
        });

        Schema::table('stock_dimensions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('serial_id');
        });
        Schema::dropIfExists('serial_numbers');
        Schema::dropIfExists('stock_dimensions');
        Schema::dropIfExists('batches');
        Schema::dropIfExists('warehouse_locations');
    }
};
