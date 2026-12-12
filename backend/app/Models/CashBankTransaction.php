<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashBankTransaction extends Model
{
    protected $fillable = ['transaction_no', 'account_id', 'transaction_type', 'transaction_date', 'currency_id', 'exchange_rate', 'amount', 'base_amount', 'source_type', 'source_id', 'status', 'journal_entry_id'];

    protected function casts(): array
    {
        return ['transaction_date' => 'date', 'exchange_rate' => 'decimal:8', 'amount' => 'decimal:4', 'base_amount' => 'decimal:4'];
    }

    public function account(): BelongsTo { return $this->belongsTo(CashBankAccount::class, 'account_id'); }
    public function currency(): BelongsTo { return $this->belongsTo(Currency::class); }
    public function journalEntry(): BelongsTo { return $this->belongsTo(JournalEntry::class); }
}
