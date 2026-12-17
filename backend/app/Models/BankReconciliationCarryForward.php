<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankReconciliationCarryForward extends Model
{
    protected $fillable = ['bank_account_id', 'branch_id', 'journal_line_id', 'source_import_id', 'cleared_by_statement_line_id', 'cleared_at'];

    protected function casts(): array
    {
        return ['cleared_at' => 'date'];
    }

    public function journalLine(): BelongsTo
    {
        return $this->belongsTo(JournalLine::class);
    }

    public function sourceImport(): BelongsTo
    {
        return $this->belongsTo(BankStatementImport::class, 'source_import_id');
    }

    public function clearedByStatementLine(): BelongsTo
    {
        return $this->belongsTo(BankStatementLine::class, 'cleared_by_statement_line_id');
    }
}
