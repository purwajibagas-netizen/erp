<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class JournalEntry extends Model
{
    protected static function booted(): void
    {
        static::updating(static function (self $entry): void {
            if ($entry->getOriginal('status') === 'posted') {
                throw new LogicException('Posted journal entries are immutable; create a reversal entry instead.');
            }
        });

        static::deleting(static function (self $entry): void {
            if ($entry->status === 'posted') {
                throw new LogicException('Posted journal entries cannot be deleted; create a reversal entry instead.');
            }
        });
    }

    protected $fillable = [
        'journal_no', 'branch_id', 'period_id', 'journal_date', 'description',
        'currency_id', 'exchange_rate', 'status', 'source_type', 'source_id',
        'posted_at', 'reversed_entry_id', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return ['journal_date' => 'date', 'posted_at' => 'datetime', 'exchange_rate' => 'decimal:8'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class)->orderBy('line_no');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(FinancialPeriod::class, 'period_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }
}
