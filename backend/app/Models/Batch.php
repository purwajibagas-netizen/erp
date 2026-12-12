<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Batch extends Model
{
    protected $fillable = [
        'product_id', 'batch_no', 'manufacture_date', 'expiry_date', 'supplier_id',
        'status', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'supplier_id' => 'integer',
            'manufacture_date' => 'date',
            'expiry_date' => 'date',
        ];
    }

    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function supplier(): BelongsTo { return $this->belongsTo(Supplier::class); }
    public function dimensions(): HasMany { return $this->hasMany(StockDimension::class); }
}