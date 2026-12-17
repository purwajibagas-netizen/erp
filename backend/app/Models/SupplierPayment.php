<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class SupplierPayment extends Model
{
    protected static function booted(): void
    {
        static::updating(static function (self $payment): void {
            if ($payment->getOriginal('status') === 'posted') {
                throw new LogicException('Posted supplier payments are immutable; use a reversal workflow.');
            }
        });

        static::deleting(static function (self $payment): void {
            if ($payment->status === 'posted') {
                throw new LogicException('Posted supplier payments cannot be deleted; use a reversal workflow.');
            }
        });
    }

    protected $fillable = ['payment_no', 'supplier_id', 'branch_id', 'currency_id', 'bank_account_id', 'journal_entry_id', 'payment_date', 'amount', 'payment_method', 'reference_no', 'status', 'created_by'];

    protected function casts(): array
    {
        return ['payment_date' => 'date', 'amount' => 'decimal:4'];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'bank_account_id');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(SupplierPaymentAllocation::class);
    }

    public function reversal(): HasOne
    {
        return $this->hasOne(SupplierPaymentReversal::class);
    }
}
