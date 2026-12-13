<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesOrderItem extends Model
{
    protected $fillable = ['sales_order_id', 'line_no', 'product_id', 'variant_id', 'qty_ordered', 'qty_reserved', 'qty_delivered', 'qty_invoiced', 'unit_id', 'unit_price', 'discount_rate', 'tax_code_id', 'line_total'];
    protected function casts(): array { return ['qty_ordered'=>'decimal:6','qty_reserved'=>'decimal:6','qty_delivered'=>'decimal:6','qty_invoiced'=>'decimal:6','unit_price'=>'decimal:4','discount_rate'=>'decimal:4','line_total'=>'decimal:4']; }
    public function salesOrder(): BelongsTo { return $this->belongsTo(SalesOrder::class); }\n    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function variant(): BelongsTo { return $this->belongsTo(ProductVariant::class); }
    public function unit(): BelongsTo { return $this->belongsTo(Unit::class); }
}