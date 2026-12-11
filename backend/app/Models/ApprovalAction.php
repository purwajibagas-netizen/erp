<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApprovalAction extends Model
{
    protected $fillable = ['approval_request_id', 'approval_request_step_id', 'actor_id', 'action', 'comment', 'acted_at', 'metadata'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \\LogicException('Approval actions are append-only.'));
        static::deleting(fn () => throw new \\LogicException('Approval actions are append-only.'));
    }

    protected function casts(): array
    {
        return ['acted_at' => 'datetime', 'metadata' => 'array'];
    }
}
