<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockConditionBalance extends Model
{
    protected $fillable = ['stock_dimension_id', 'condition_code', 'quantity'];

    protected function casts(): array
    {
        return ['stock_dimension_id' => 'integer', 'quantity' => 'decimal:6'];
    }

    public function dimension(): BelongsTo
    {
        return $this->belongsTo(StockDimension::class, 'stock_dimension_id');
    }
}
