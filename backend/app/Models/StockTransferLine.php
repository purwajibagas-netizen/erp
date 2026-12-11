<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockTransferLine extends Model
{
    protected $fillable = ['stock_transfer_id', 'product_id', 'variant_id', 'quantity'];

    protected function casts(): array
    {
        return ['stock_transfer_id' => 'integer', 'product_id' => 'integer', 'variant_id' => 'integer', 'quantity' => 'decimal:6'];
    }

    public function transfer(): BelongsTo { return $this->belongsTo(StockTransfer::class, 'stock_transfer_id'); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function variant(): BelongsTo { return $this->belongsTo(ProductVariant::class, 'variant_id'); }
}
