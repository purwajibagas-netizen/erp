<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesOrder extends Model
{
    protected $fillable = ['document_no', 'branch_id', 'customer_id', 'quotation_id', 'order_date', 'currency_id', 'exchange_rate', 'status', 'subtotal', 'tax_total', 'grand_total', 'created_by'];

    protected function casts(): array
    {
        return ['order_date' => 'date', 'exchange_rate' => 'decimal:8', 'subtotal' => 'decimal:4', 'tax_total' => 'decimal:4', 'grand_total' => 'decimal:4', 'approved_at' => 'datetime'];
    }

    public function items(): HasMany { return $this->hasMany(SalesOrderItem::class)->orderBy('line_no'); }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function currency(): BelongsTo { return $this->belongsTo(Currency::class); }
}