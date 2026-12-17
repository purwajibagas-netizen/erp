<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class ThreeWayMatchAllocation extends Model {
    protected $fillable = ['purchase_invoice_item_id','purchase_order_item_id','goods_receipt_item_id','matched_qty','matched_amount','variance_qty','variance_amount','result_status'];
    protected function casts(): array { return ['matched_qty'=>'decimal:6','matched_amount'=>'decimal:4','variance_qty'=>'decimal:6','variance_amount'=>'decimal:4']; }
    public function invoiceItem(): BelongsTo { return $this->belongsTo(PurchaseInvoiceItem::class,'purchase_invoice_item_id'); }
    public function purchaseOrderItem(): BelongsTo { return $this->belongsTo(PurchaseOrderItem::class); }
    public function goodsReceiptItem(): BelongsTo { return $this->belongsTo(GoodsReceiptItem::class); }
    public function serialAllocations(): \Illuminate\Database\Eloquent\Relations\HasMany { return $this->hasMany(ThreeWayMatchAllocationSerial::class, 'three_way_match_allocation_id'); }
}
