<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryReceiptCostResolution extends Model
{
    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Receipt cost resolutions are immutable; create a new controlled adjustment record.'));
        static::deleting(fn () => throw new \LogicException('Receipt cost resolutions are immutable and cannot be deleted.'));
    }

    protected $fillable = ['goods_receipt_item_id', 'purchase_invoice_item_id', 'currency_id', 'exchange_rate_snapshot', 'resolved_quantity', 'source_goods_amount', 'source_discount_amount', 'source_tax_amount', 'source_recoverable_tax_amount', 'source_nonrecoverable_tax_amount', 'source_landed_cost_amount', 'base_goods_amount', 'base_discount_amount', 'base_recoverable_tax_amount', 'base_nonrecoverable_tax_amount', 'base_landed_cost_amount', 'base_total_cost', 'allocation_basis', 'allocation_evidence', 'resolver_version', 'resolved_by', 'resolved_at'];

    protected function casts(): array
    {
        return ['exchange_rate_snapshot' => 'decimal:8', 'resolved_quantity' => 'decimal:6', 'source_goods_amount' => 'decimal:4', 'source_discount_amount' => 'decimal:4', 'source_tax_amount' => 'decimal:4', 'source_recoverable_tax_amount' => 'decimal:4', 'source_nonrecoverable_tax_amount' => 'decimal:4', 'source_landed_cost_amount' => 'decimal:4', 'base_goods_amount' => 'decimal:4', 'base_discount_amount' => 'decimal:4', 'base_recoverable_tax_amount' => 'decimal:4', 'base_nonrecoverable_tax_amount' => 'decimal:4', 'base_landed_cost_amount' => 'decimal:4', 'base_total_cost' => 'decimal:4', 'allocation_evidence' => 'array', 'resolved_at' => 'datetime'];
    }

    public function receiptItem(): BelongsTo { return $this->belongsTo(GoodsReceiptItem::class, 'goods_receipt_item_id'); }
    public function invoiceItem(): BelongsTo { return $this->belongsTo(PurchaseInvoiceItem::class, 'purchase_invoice_item_id'); }
    public function layers(): HasMany { return $this->hasMany(InventoryCostLayer::class, 'receipt_cost_resolution_id'); }
}
