<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GoodsReceiptItem extends Model
{
    protected $fillable = ['goods_receipt_id', 'purchase_order_item_id', 'product_id', 'unit_id', 'batch_id', 'serial_id', 'stock_dimension_id', 'qty_received', 'valuation_status', 'valuation_resolved_qty'];

    protected function casts(): array
    {
        return ['goods_receipt_id' => 'integer', 'purchase_order_item_id' => 'integer', 'product_id' => 'integer', 'unit_id' => 'integer', 'batch_id' => 'integer', 'serial_id' => 'integer', 'stock_dimension_id' => 'integer', 'qty_received' => 'decimal:6', 'valuation_resolved_qty' => 'decimal:6'];
    }

    public function costResolutions(): HasMany { return $this->hasMany(InventoryReceiptCostResolution::class, 'goods_receipt_item_id'); }
    public function goodsReceipt(): BelongsTo { return $this->belongsTo(GoodsReceipt::class); }
    public function purchaseOrderItem(): BelongsTo { return $this->belongsTo(PurchaseOrderItem::class); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function unit(): BelongsTo { return $this->belongsTo(Unit::class); }
    public function serial(): BelongsTo { return $this->belongsTo(SerialNumber::class, 'serial_id'); }
    public function batch(): BelongsTo { return $this->belongsTo(Batch::class); }
    public function stockDimension(): BelongsTo { return $this->belongsTo(StockDimension::class, 'stock_dimension_id'); }
    public function serialLinks(): HasMany { return $this->hasMany(GoodsReceiptItemSerial::class); }
}
