<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankReconciliationLine extends Model
{
    protected $fillable = ['bank_transaction_id', 'statement_date', 'statement_ref', 'statement_amount', 'match_status'];

    protected function casts(): array
    {
        return ['statement_date' => 'date', 'statement_amount' => 'decimal:4'];
    }

    public function reconciliation(): BelongsTo { return $this->belongsTo(BankReconciliation::class, 'reconciliation_id'); }
    public function bankTransaction(): BelongsTo { return $this->belongsTo(CashBankTransaction::class, 'bank_transaction_id'); }
}
