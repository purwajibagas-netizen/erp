<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeliveryOrderItem extends Model
{
    protected $fillable = [
        'delivery_order_id', 'line_no', 'sales_order_item_id', 'stock_reservation_id', 'product_id',
        'variant_id', 'qty', 'unit_id',
    ];

    protected function casts(): array
    {
        return [
            'delivery_order_id' => 'integer',
            'line_no' => 'integer',
            'sales_order_item_id' => 'integer',
            'stock_reservation_id' => 'integer',
            'product_id' => 'integer',
            'variant_id' => 'integer',
            'qty' => 'decimal:6',
            'unit_id' => 'integer',
        ];
    }

    public function deliveryOrder(): BelongsTo { return $this->belongsTo(DeliveryOrder::class); }
    public function stockReservation(): BelongsTo { return $this->belongsTo(StockReservation::class, 'stock_reservation_id'); }
    public function salesOrderItem(): BelongsTo { return $this->belongsTo(SalesOrderItem::class); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function variant(): BelongsTo { return $this->belongsTo(ProductVariant::class, 'variant_id'); }
    public function unit(): BelongsTo { return $this->belongsTo(Unit::class); }
}
