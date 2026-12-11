<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GoodsReceipt extends Model
{
    protected $fillable = ['document_no', 'purchase_order_id', 'branch_id', 'warehouse_id', 'received_at', 'status', 'created_by'];

    protected function casts(): array
    {
        return ['purchase_order_id' => 'integer', 'branch_id' => 'integer', 'warehouse_id' => 'integer', 'received_at' => 'date', 'created_by' => 'integer'];
    }

    public function purchaseOrder(): BelongsTo { return $this->belongsTo(PurchaseOrder::class); }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function warehouse(): BelongsTo { return $this->belongsTo(Warehouse::class); }
    public function items(): HasMany { return $this->hasMany(GoodsReceiptItem::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
}
