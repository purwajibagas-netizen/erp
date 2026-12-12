<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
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
        DB::statement('ALTER TABLE invoice_source_allocations DROP CHECK chk_invoice_source_exactly_one');
    }
};
