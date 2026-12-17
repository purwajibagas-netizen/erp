<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ThreeWayMatchAllocationSerial extends Model
{
    protected $fillable = ['three_way_match_allocation_id', 'goods_receipt_item_serial_id'];

    public function allocation(): BelongsTo
    {
        return $this->belongsTo(ThreeWayMatchAllocation::class, 'three_way_match_allocation_id');
    }

    public function receiptSerial(): BelongsTo
    {
        return $this->belongsTo(GoodsReceiptItemSerial::class, 'goods_receipt_item_serial_id');
    }
}
