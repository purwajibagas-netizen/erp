<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockOpnameItem extends Model
{
    protected $fillable = ['opname_id', 'stock_dimension_id', 'system_qty', 'counted_qty', 'variance_qty', 'recount_status', 'count_round', 'count_notes', 'counted_by', 'counted_at', 'positive_variance_unit_cost_base', 'positive_variance_source_reference'];
    protected function casts(): array { return ['system_qty' => 'decimal:6', 'counted_qty' => 'decimal:6', 'variance_qty' => 'decimal:6', 'count_round' => 'integer', 'counted_at' => 'datetime', 'positive_variance_unit_cost_base' => 'decimal:8']; }
    public function opname(): BelongsTo { return $this->belongsTo(StockOpname::class, 'opname_id'); }
    public function dimension(): BelongsTo { return $this->belongsTo(StockDimension::class, 'stock_dimension_id'); }
    public function counter(): BelongsTo { return $this->belongsTo(User::class, 'counted_by'); }
}
