<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StockOpnameSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_stock_opname_tables_expose_quantity_reconciliation_and_audit_fields(): void
    {
        $this->assertTrue(Schema::hasTable('stock_opnames'));
        $this->assertTrue(Schema::hasColumns('stock_opnames', [
            'opname_no',
            'branch_id',
            'warehouse_id',
            'count_mode',
            'status',
            'cutoff_at',
            'created_by',
            'approved_by',
            'posted_by',
            'closed_by',
            'posting_uuid',
        ]));

        $this->assertTrue(Schema::hasTable('stock_opname_items'));
        $this->assertTrue(Schema::hasColumns('stock_opname_items', [
            'stock_opname_id',
            'stock_dimension_id',
            'cutoff_on_hand',
            'counted_quantity',
            'counted_at',
            'counted_by',
            'movement_delta_at_count',
            'expected_at_count',
            'variance_quantity',
            'recount_quantity',
            'recounted_at',
            'recounted_by',
            'count_status',
        ]));
    }
}
