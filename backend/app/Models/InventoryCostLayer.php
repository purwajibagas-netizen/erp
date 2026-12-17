<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryCostLayer extends Model
{
    protected $fillable = ['receipt_cost_resolution_id', 'source_cost_layer_id', 'goods_receipt_item_id', 'stock_dimension_id', 'product_id', 'branch_id', 'warehouse_id', 'layer_date', 'received_quantity', 'remaining_quantity', 'unit_cost_base', 'original_total_cost_base', 'status'];

    protected function casts(): array
    {
        return ['layer_date' => 'datetime', 'received_quantity' => 'decimal:6', 'remaining_quantity' => 'decimal:6', 'unit_cost_base' => 'decimal:8', 'original_total_cost_base' => 'decimal:4'];
    }

    public function sourceLayer(): BelongsTo { return $this->belongsTo(self::class, 'source_cost_layer_id'); }
    public function resolution(): BelongsTo { return $this->belongsTo(InventoryReceiptCostResolution::class, 'receipt_cost_resolution_id'); }
    public function receiptItem(): BelongsTo { return $this->belongsTo(GoodsReceiptItem::class, 'goods_receipt_item_id'); }
    public function dimension(): BelongsTo { return $this->belongsTo(StockDimension::class, 'stock_dimension_id'); }
    public function movements(): HasMany { return $this->hasMany(InventoryCostLayerMovement::class, 'cost_layer_id'); }
    public function consumptions(): HasMany { return $this->hasMany(InventoryCostConsumption::class, 'cost_layer_id'); }
}
