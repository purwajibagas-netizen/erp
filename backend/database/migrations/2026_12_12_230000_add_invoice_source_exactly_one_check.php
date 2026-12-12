<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            DB::statement("
                CREATE TRIGGER trg_invoice_source_exactly_one_insert
                BEFORE INSERT ON invoice_source_allocations
                WHEN NOT (
                    (NEW.sales_order_item_id IS NOT NULL AND NEW.delivery_order_item_id IS NULL)
                    OR
                    (NEW.sales_order_item_id IS NULL AND NEW.delivery_order_item_id IS NOT NULL)
                )
                BEGIN
                    SELECT RAISE(ABORT, 'invoice source allocation requires exactly one source');
                END
            ");
            DB::statement("
                CREATE TRIGGER trg_invoice_source_exactly_one_update
                BEFORE UPDATE OF sales_order_item_id, delivery_order_item_id ON invoice_source_allocations
                WHEN NOT (
                    (NEW.sales_order_item_id IS NOT NULL AND NEW.delivery_order_item_id IS NULL)
                    OR
                    (NEW.sales_order_item_id IS NULL AND NEW.delivery_order_item_id IS NOT NULL)
                )
                BEGIN
                    SELECT RAISE(ABORT, 'invoice source allocation requires exactly one source');
                END
            ");

            return;
        }

        DB::statement(
            'ALTER TABLE invoice_source_allocations
             ADD CONSTRAINT chk_invoice_source_exactly_one
             CHECK (
                 (sales_order_item_id IS NOT NULL AND delivery_order_item_id IS NULL)
                 OR
                 (sales_order_item_id IS NULL AND delivery_order_item_id IS NOT NULL)
             )'
        );
    }

    public function down(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            DB::statement('DROP TRIGGER IF EXISTS trg_invoice_source_exactly_one_insert');
            DB::statement('DROP TRIGGER IF EXISTS trg_invoice_source_exactly_one_update');

            return;
        }

        DB::statement('ALTER TABLE invoice_source_allocations DROP CHECK chk_invoice_source_exactly_one');
    }
};
