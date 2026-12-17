<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class BankReconciliationAuditEvent extends Model
{
    protected $fillable = ['bank_statement_import_id', 'bank_statement_line_id', 'actor_id', 'event_type', 'entity_type', 'entity_id', 'details', 'occurred_at'];

    protected function casts(): array
    {
        return ['details' => 'array', 'occurred_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Bank reconciliation audit events are immutable.'));
        static::deleting(fn () => throw new LogicException('Bank reconciliation audit events are immutable.'));
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
