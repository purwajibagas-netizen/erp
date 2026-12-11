<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkflowStep extends Model
{
    protected $fillable = ['workflow_version_id', 'step_no', 'name', 'approval_mode', 'approver_type', 'approver_role_id', 'approver_user_id', 'branch_id', 'currency_id', 'min_amount', 'max_amount', 'is_required'];

    protected function casts(): array
    {
        return ['min_amount' => 'decimal:4', 'max_amount' => 'decimal:4', 'is_required' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $step): void {
            $version = WorkflowVersion::query()->find($step->workflow_version_id);
            if ($version && $version->status === 'published') {
                throw new \\LogicException('Steps in a published workflow version are immutable. Create a new version instead.');
            }
        });
        static::deleting(function (self $step): void {
            if ($step->version()->where('status', 'published')->exists()) {
                throw new \\LogicException('Steps in a published workflow version cannot be deleted.');
            }
        });
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(WorkflowVersion::class, 'workflow_version_id');
    }
}
