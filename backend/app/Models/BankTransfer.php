<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BankTransfer extends Model
{
    protected $fillable = [
        'transfer_no', 'from_account_id', 'to_account_id', 'transfer_date', 'currency_id',
        'amount', 'fee_amount', 'status', 'external_bank_reference', 'approval_request_id', 'journal_entry_id',
        'reversal_journal_entry_id', 'posted_at',
        'settlement_confirmed_at', 'settlement_confirmed_by', 'reversed_at',
        'reversed_by', 'reversal_reason',
    ];

    protected function casts(): array
    {
        return [
            'transfer_date' => 'date',
            'amount' => 'decimal:4',
            'fee_amount' => 'decimal:4',
            'posted_at' => 'datetime',
            'settlement_confirmed_at' => 'datetime',
            'reversed_at' => 'datetime',
        ];
    }

    public function fromAccount(): BelongsTo { return $this->belongsTo(CashBankAccount::class, 'from_account_id'); }
    public function toAccount(): BelongsTo { return $this->belongsTo(CashBankAccount::class, 'to_account_id'); }
    public function currency(): BelongsTo { return $this->belongsTo(Currency::class); }
    public function approvalRequest(): BelongsTo { return $this->belongsTo(ApprovalRequest::class); }
    public function journalEntry(): BelongsTo { return $this->belongsTo(JournalEntry::class); }
    public function reversalJournalEntry(): BelongsTo { return $this->belongsTo(JournalEntry::class, 'reversal_journal_entry_id'); }
    public function settlementConfirmedBy(): BelongsTo { return $this->belongsTo(User::class, 'settlement_confirmed_by'); }
    public function reversedBy(): BelongsTo { return $this->belongsTo(User::class, 'reversed_by'); }
    public function duplicateOverrideAudits(): HasMany { return $this->hasMany(BankTransferDuplicateOverrideAudit::class); }
}
