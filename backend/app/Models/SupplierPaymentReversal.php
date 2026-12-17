<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierPaymentReversal extends Model
{
    protected $fillable = ['supplier_payment_id', 'journal_entry_id', 'reversal_date', 'reason', 'created_by'];

    protected function casts(): array
    {
        return ['reversal_date' => 'date'];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(SupplierPayment::class, 'supplier_payment_id');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }
}
