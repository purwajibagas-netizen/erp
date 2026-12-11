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

    public function version(): BelongsTo
    {
        return $this->belongsTo(WorkflowVersion::class, 'workflow_version_id');
    }
}
