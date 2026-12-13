<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BankReconciliation extends Model
{
    protected $fillable = ['account_id', 'statement_start', 'statement_end', 'opening_balance', 'closing_balance', 'status', 'reconciled_by'];

    protected function casts(): array
    {
        return ['statement_start' => 'date', 'statement_end' => 'date', 'opening_balance' => 'decimal:4', 'closing_balance' => 'decimal:4'];
    }

    public function account(): BelongsTo { return $this->belongsTo(CashBankAccount::class, 'account_id'); }
    public function lines(): HasMany { return $this->hasMany(BankReconciliationLine::class, 'reconciliation_id'); }
}
