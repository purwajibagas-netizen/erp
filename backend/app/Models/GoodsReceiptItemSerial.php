<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoodsReceiptItemSerial extends Model
{
    protected $fillable = ['goods_receipt_item_id', 'serial_id', 'stock_dimension_id'];

    protected function casts(): array
    {
        return [
            'goods_receipt_item_id' => 'integer',
            'serial_id' => 'integer',
            'stock_dimension_id' => 'integer',
        ];
    }

    public function goodsReceiptItem(): BelongsTo { return $this->belongsTo(GoodsReceiptItem::class); }
    public function serial(): BelongsTo { return $this->belongsTo(SerialNumber::class); }
    public function stockDimension(): BelongsTo { return $this->belongsTo(StockDimension::class, 'stock_dimension_id'); }
    public function matchAllocation(): \Illuminate\Database\Eloquent\Relations\HasOne { return $this->hasOne(ThreeWayMatchAllocationSerial::class, 'goods_receipt_item_serial_id'); }
}
