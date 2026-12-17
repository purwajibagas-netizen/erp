<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseReturnItemSerial extends Model
{
    protected $fillable = ['purchase_return_item_id', 'goods_receipt_item_serial_id'];

    public function purchaseReturnItem(): BelongsTo { return $this->belongsTo(PurchaseReturnItem::class); }
    public function goodsReceiptItemSerial(): BelongsTo { return $this->belongsTo(GoodsReceiptItemSerial::class); }
}
