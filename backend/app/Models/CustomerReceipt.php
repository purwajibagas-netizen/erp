<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;\nuse Illuminate\Database\Eloquent\Relations\HasMany;

class CustomerReceipt extends Model
{
    protected $fillable = ['document_no', 'branch_id', 'customer_id', 'receipt_date', 'payment_method_id', 'cash_bank_account_id', 'currency_id', 'exchange_rate', 'amount', 'status', 'reference_no'];

    protected function casts(): array
    {
        return ['receipt_date' => 'date', 'exchange_rate' => 'decimal:8', 'amount' => 'decimal:4'];
    }

    public function allocations(): HasMany { return $this->hasMany(CustomerReceiptAllocation::class); }\n\n    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function paymentMethod(): BelongsTo { return $this->belongsTo(PaymentMethod::class); }
    public function cashBankAccount(): BelongsTo { return $this->belongsTo(CashBankAccount::class); }
    public function currency(): BelongsTo { return $this->belongsTo(Currency::class); }
}
