<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class InvoiceSourceAllocation extends Model {
 protected $fillable=['sales_invoice_item_id','sales_order_item_id','delivery_order_item_id','allocated_qty','allocated_amount'];
 protected function casts(): array { return ['allocated_qty'=>'decimal:6','allocated_amount'=>'decimal:4']; }
 public function invoiceItem(): BelongsTo { return $this->belongsTo(SalesInvoiceItem::class,'sales_invoice_item_id'); }
 public function salesOrderItem(): BelongsTo { return $this->belongsTo(SalesOrderItem::class); }
 public function deliveryOrderItem(): BelongsTo { return $this->belongsTo(DeliveryOrderItem::class); }
}