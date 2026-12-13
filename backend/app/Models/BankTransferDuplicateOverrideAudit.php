<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;

class BankTransferDuplicateOverrideAudit extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'bank_transfer_id', 'actor_id', 'duplicate_transfer_ids', 'matched_criteria', 'reason', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'duplicate_transfer_ids' => 'array',
            'matched_criteria' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \\LogicException('Bank transfer duplicate override audits are append-only.'));
        static::deleting(fn () => throw new \\LogicException('Bank transfer duplicate override audits are append-only.'));
    }

    public function bankTransfer(): BelongsTo
    {
        return $this->belongsTo(BankTransfer::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
