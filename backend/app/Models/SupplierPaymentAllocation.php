<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class SupplierPaymentAllocation extends Model
{
    protected static function booted(): void
    {
        $guardPostedPayment = static function (self $allocation): void {
            if ($allocation->payment()->where('status', 'posted')->exists()) {
                throw new LogicException('Allocations of posted supplier payments are immutable.');
            }
        };

        static::updating($guardPostedPayment);
        static::deleting($guardPostedPayment);
    }

    protected $fillable = ['supplier_payment_id', 'ap_open_item_id', 'allocated_amount'];

    protected function casts(): array
    {
        return ['allocated_amount' => 'decimal:4'];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(SupplierPayment::class, 'supplier_payment_id');
    }

    public function openItem(): BelongsTo
    {
        return $this->belongsTo(ApOpenItem::class, 'ap_open_item_id');
    }
}
