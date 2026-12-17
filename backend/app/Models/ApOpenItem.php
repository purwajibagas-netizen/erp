<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ApOpenItem extends Model
{
    protected $fillable = ['purchase_invoice_id', 'supplier_id', 'branch_id', 'currency_id', 'ap_account_id', 'invoice_date', 'due_date', 'original_amount', 'outstanding_amount', 'status'];

    protected function casts(): array
    {
        return ['invoice_date' => 'date', 'due_date' => 'date', 'original_amount' => 'decimal:4', 'outstanding_amount' => 'decimal:4'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoice::class, 'purchase_invoice_id');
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

    public function account(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'ap_account_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(SupplierPaymentAllocation::class);
    }
}
