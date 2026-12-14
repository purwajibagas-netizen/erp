<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
use Illuminate\\Database\\Eloquent\\Relations\\HasMany;

class TaxCode extends Model
{
    protected $fillable = [
        'tax_type_id', 'code', 'name', 'calculation_method', 'application_scope',
        'price_mode', 'recoverability', 'is_active', 'effective_from', 'effective_to',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'effective_from' => 'date', 'effective_to' => 'date'];
    }

    public function taxType(): BelongsTo
    {
        return $this->belongsTo(TaxType::class);
    }

    public function rates(): HasMany
    {
        return $this->hasMany(TaxRate::class);
    }
}
