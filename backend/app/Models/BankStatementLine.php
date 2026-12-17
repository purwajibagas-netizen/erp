<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankStatementLine extends Model
{
    protected $fillable = ['bank_statement_import_id', 'bank_account_id', 'transaction_date', 'description', 'reference', 'amount', 'running_balance', 'fingerprint', 'matched_journal_line_id', 'matched_by', 'matched_at', 'adjustment_type', 'adjustment_account_id', 'adjustment_reason', 'adjusted_by', 'adjusted_at'];

    protected function casts(): array
    {
        return ['transaction_date' => 'date', 'amount' => 'decimal:4', 'running_balance' => 'decimal:4', 'matched_at' => 'datetime', 'adjusted_at' => 'datetime'];
    }

    public function import(): BelongsTo
    {
        return $this->belongsTo(BankStatementImport::class, 'bank_statement_import_id');
    }

    public function matchedJournalLine(): BelongsTo
    {
        return $this->belongsTo(JournalLine::class, 'matched_journal_line_id');
    }
}
