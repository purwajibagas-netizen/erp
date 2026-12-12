<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SerialNumber extends Model
{
    protected $fillable = [
        'product_id', 'serial_no', 'batch_id', 'status',
        'current_stock_dimension_id', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'batch_id' => 'integer',
            'current_stock_dimension_id' => 'integer',
        ];
    }

    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function batch(): BelongsTo { return $this->belongsTo(Batch::class); }
    public function currentDimension(): BelongsTo { return $this->belongsTo(StockDimension::class, 'current_stock_dimension_id'); }
}