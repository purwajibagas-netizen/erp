<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DeliveryOrder extends Model
{
    protected $fillable = [
        'document_no', 'branch_id', 'warehouse_id', 'sales_order_id',
        'customer_id', 'delivery_date', 'status', 'shipped_at', 'posted_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'branch_id' => 'integer',
            'warehouse_id' => 'integer',
            'sales_order_id' => 'integer',
            'customer_id' => 'integer',
            'delivery_date' => 'date',
            'shipped_at' => 'datetime',
            'posted_at' => 'datetime',
            'created_by' => 'integer',
        ];
    }

    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function warehouse(): BelongsTo { return $this->belongsTo(Warehouse::class); }
    public function salesOrder(): BelongsTo { return $this->belongsTo(SalesOrder::class); }
    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function items(): HasMany { return $this->hasMany(DeliveryOrderItem::class)->orderBy('line_no'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
}
