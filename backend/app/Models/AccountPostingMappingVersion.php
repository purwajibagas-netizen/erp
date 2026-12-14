<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AccountPostingMappingVersion extends Model
{
    protected $fillable = [
        'mapping_code', 'mapping_name', 'source_module', 'source_event_key',
        'event_schema_version', 'effect_key', 'effective_from', 'effective_to',
        'version', 'status', 'created_by', 'activated_by', 'activated_at',
    ];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'effective_to' => 'date',
            'activated_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    public function legs(): HasMany
    {
        return $this->hasMany(AccountPostingMappingLeg::class, 'mapping_version_id')->orderBy('line_no');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function activator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'activated_by');
    }
}