<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierReturnDispatchSerial extends Model
{
    protected $fillable = ['supplier_return_dispatch_id', 'purchase_return_item_serial_id', 'stock_ledger_id', 'cost_layer_id', 'serial_id', 'quantity', 'unit_cost_base', 'total_cost_base'];

    public function dispatch(): BelongsTo { return $this->belongsTo(SupplierReturnDispatch::class, 'supplier_return_dispatch_id'); }
    public function allocation(): BelongsTo { return $this->belongsTo(PurchaseReturnItemSerial::class, 'purchase_return_item_serial_id'); }
    public function ledger(): BelongsTo { return $this->belongsTo(StockLedger::class, 'stock_ledger_id'); }
    public function costLayer(): BelongsTo { return $this->belongsTo(InventoryCostLayer::class, 'cost_layer_id'); }
    public function serial(): BelongsTo { return $this->belongsTo(SerialNumber::class); }
}
