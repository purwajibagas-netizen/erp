<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class JournalLine extends Model
{
    protected static function booted(): void
    {
        $guardPostedEntry = static function (self $line): void {
            if ($line->journalEntry()->where('status', 'posted')->exists()) {
                throw new LogicException('Lines of posted journal entries are immutable.');
            }
        };

        static::updating($guardPostedEntry);
        static::deleting($guardPostedEntry);
    }

    protected $fillable = [
        'journal_entry_id', 'line_no', 'account_id', 'branch_id', 'currency_id',
        'foreign_debit', 'foreign_credit', 'base_debit', 'base_credit',
        'description', 'customer_id', 'supplier_id', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'foreign_debit' => 'decimal:4', 'foreign_credit' => 'decimal:4',
            'base_debit' => 'decimal:4', 'base_credit' => 'decimal:4',
        ];
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'account_id');
    }
}
