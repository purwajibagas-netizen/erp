<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankTransfer extends Model
{
    protected $fillable = ['transfer_no', 'from_account_id', 'to_account_id', 'transfer_date', 'currency_id', 'amount', 'fee_amount', 'status'];

    protected function casts(): array
    {
        return ['transfer_date' => 'date', 'amount' => 'decimal:4', 'fee_amount' => 'decimal:4'];
    }

    public function fromAccount(): BelongsTo { return $this->belongsTo(CashBankAccount::class, 'from_account_id'); }
    public function toAccount(): BelongsTo { return $this->belongsTo(CashBankAccount::class, 'to_account_id'); }
    public function currency(): BelongsTo { return $this->belongsTo(Currency::class); }
}
