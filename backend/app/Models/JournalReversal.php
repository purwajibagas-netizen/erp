<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JournalReversal extends Model
{
    protected $fillable = ['original_journal_id', 'reversal_journal_id', 'reason', 'reversed_at', 'reversed_by'];

    protected function casts(): array
    {
        return ['reversed_at' => 'datetime'];
    }

    public function original(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'original_journal_id');
    }

    public function reversal(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'reversal_journal_id');
    }
}
