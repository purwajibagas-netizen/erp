<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockConditionMovement extends Model
{
    protected $fillable = [
        'event_id', 'stock_dimension_id', 'from_condition', 'to_condition', 'quantity',
        'source_type', 'source_id', 'source_line_id', 'created_by', 'metadata', 'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'stock_dimension_id' => 'integer', 'quantity' => 'decimal:6',
            'source_id' => 'integer', 'source_line_id' => 'integer',
            'created_by' => 'integer', 'metadata' => 'array', 'occurred_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Stock condition movements are immutable.'));
        static::deleting(fn () => throw new \LogicException('Stock condition movements cannot be deleted.'));
    }

    public function dimension(): BelongsTo
    {
        return $this->belongsTo(StockDimension::class, 'stock_dimension_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
