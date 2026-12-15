<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;

class StockOpnameItem extends Model
{
    protected $fillable = [
        'stock_opname_id', 'stock_dimension_id', 'cutoff_on_hand',
        'counted_quantity', 'counted_at', 'counted_by',
        'movement_delta_at_count', 'expected_at_count', 'variance_quantity',
        'recount_quantity', 'recounted_at', 'recounted_by',
        'count_status', 'variance_reason',
    ];

    protected function casts(): array
    {
        return [
            'stock_opname_id' => 'integer',
            'stock_dimension_id' => 'integer',
            'cutoff_on_hand' => 'decimal:6',
            'counted_quantity' => 'decimal:6',
            'counted_at' => 'datetime',
            'counted_by' => 'integer',
            'movement_delta_at_count' => 'decimal:6',
            'expected_at_count' => 'decimal:6',
            'variance_quantity' => 'decimal:6',
            'recount_quantity' => 'decimal:6',
            'recounted_at' => 'datetime',
            'recounted_by' => 'integer',
        ];
    }

    public function opname(): BelongsTo { return $this->belongsTo(StockOpname::class, 'stock_opname_id'); }
    public function dimension(): BelongsTo { return $this->belongsTo(StockDimension::class, 'stock_dimension_id'); }
    public function counter(): BelongsTo { return $this->belongsTo(User::class, 'counted_by'); }
    public function recounter(): BelongsTo { return $this->belongsTo(User::class, 'recounted_by'); }
}
