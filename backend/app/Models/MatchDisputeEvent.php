<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class MatchDisputeEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'match_dispute_id', 'event_type', 'from_status', 'to_status',
        'actor_id', 'details', 'occurred_at',
    ];

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Match dispute audit events are immutable.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Match dispute audit events are immutable.');
        });
    }

    protected function casts(): array
    {
        return ['details' => 'array', 'occurred_at' => 'datetime'];
    }

    public function dispute(): BelongsTo
    {
        return $this->belongsTo(MatchDispute::class, 'match_dispute_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
