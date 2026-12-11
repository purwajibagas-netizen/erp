<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockBalance extends Model
{
    protected $fillable = ['warehouse_id', 'product_id', 'variant_id', 'variant_key', 'on_hand'];

    protected function casts(): array
    {
        return ['warehouse_id' => 'integer', 'product_id' => 'integer', 'variant_id' => 'integer', 'variant_key' => 'integer', 'on_hand' => 'decimal:6'];
    }

    public function warehouse(): BelongsTo { return $this->belongsTo(Warehouse::class); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function variant(): BelongsTo { return $this->belongsTo(ProductVariant::class, 'variant_id'); }
}
