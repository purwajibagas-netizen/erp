<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkflowVersion extends Model
{
    protected $fillable = ['workflow_definition_id', 'version_no', 'status', 'prevent_self_approval', 'created_by', 'published_by', 'published_at'];

    protected function casts(): array
    {
        return ['prevent_self_approval' => 'boolean', 'published_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $version): void {
            if ($version->getOriginal('status') === 'published') {
                throw new \\LogicException('Published workflow versions are immutable. Create a new version instead.');
            }
        });
        static::deleting(function (self $version): void {
            if ($version->status === 'published') {
                throw new \\LogicException('Published workflow versions cannot be deleted.');
            }
        });
    }

    public function definition(): BelongsTo
    {
        return $this->belongsTo(WorkflowDefinition::class, 'workflow_definition_id');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(WorkflowStep::class)->orderBy('step_no');
    }
}
