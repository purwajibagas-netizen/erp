<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseOrderItem extends Model
{
    protected $fillable = ['purchase_order_id', 'line_no', 'product_id', 'variant_id', 'qty_ordered', 'qty_received', 'qty_invoiced', 'unit_id', 'unit_price', 'discount_rate', 'tax_code_id', 'line_total'];

    protected function casts(): array
    {
        return ['qty_ordered' => 'decimal:6', 'qty_received' => 'decimal:6', 'qty_invoiced' => 'decimal:6', 'unit_price' => 'decimal:4', 'discount_rate' => 'decimal:4', 'line_total' => 'decimal:4'];
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
