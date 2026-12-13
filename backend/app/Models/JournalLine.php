<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JournalLine extends Model
{
    protected $fillable = [
        'line_no', 'account_id', 'branch_id', 'currency_id',
        'foreign_debit', 'foreign_credit', 'base_debit', 'base_credit',
        'description', 'customer_id', 'supplier_id',
    ];

    protected function casts(): array
    {
        return [
            'foreign_debit' => 'decimal:4',
            'foreign_credit' => 'decimal:4',
            'base_debit' => 'decimal:4',
            'base_credit' => 'decimal:4',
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
