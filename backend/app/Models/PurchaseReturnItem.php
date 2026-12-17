<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseReturnItem extends Model
{
    protected $fillable = ['purchase_return_id','goods_receipt_item_id','purchase_order_item_id','product_id','unit_id','stock_dimension_id','received_quantity_snapshot','return_quantity','disposition','condition_code','previously_issued','previously_used','partially_consumed','inspection_outcome','inspection_reason','evidence','inspected_by','inspected_at','unit_price_snapshot','creditable_amount','base_unit_cost_snapshot','base_total_cost_snapshot'];
    protected function casts(): array { return ['received_quantity_snapshot'=>'decimal:6','return_quantity'=>'decimal:6','previously_issued'=>'boolean','previously_used'=>'boolean','partially_consumed'=>'boolean','evidence'=>'array','inspected_at'=>'datetime','unit_price_snapshot'=>'decimal:4','creditable_amount'=>'decimal:4','base_unit_cost_snapshot'=>'decimal:8','base_total_cost_snapshot'=>'decimal:4']; }
    public function purchaseReturn(): BelongsTo { return $this->belongsTo(PurchaseReturn::class); }
    public function goodsReceiptItem(): BelongsTo { return $this->belongsTo(GoodsReceiptItem::class); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function serialAllocations(): HasMany { return $this->hasMany(PurchaseReturnItemSerial::class); }
    public function dimension(): BelongsTo { return $this->belongsTo(StockDimension::class,'stock_dimension_id'); }
}
