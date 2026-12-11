<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ApprovalRequest extends Model
{
    protected $fillable = ['document_type', 'document_id', 'branch_id', 'amount', 'currency_id', 'workflow_version_id', 'submitted_by', 'document_hash', 'status', 'submitted_at', 'completed_at'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4', 'submitted_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    public function steps(): HasMany
    {
        return $this->hasMany(ApprovalRequestStep::class)->orderBy('step_no')->orderBy('id');
    }

    public function actions(): HasMany
    {
        return $this->hasMany(ApprovalAction::class)->orderBy('acted_at')->orderBy('id');
    }
}
