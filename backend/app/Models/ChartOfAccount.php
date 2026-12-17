<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChartOfAccount extends Model
{
    protected $table = 'chart_of_accounts';

    protected $fillable = [
        'account_code',
        'account_name',
        'parent_id',
        'account_type',
        'normal_balance',
        'cash_bank_type',
        'is_control_account',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_control_account' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function isPostable(): bool
    {
        return $this->is_active && ! $this->children()->exists();
    }
}
