<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;

class TaxRate extends Model
{
    protected $fillable = ['tax_code_id', 'rate', 'effective_from', 'effective_to', 'source_reference'];

    protected function casts(): array
    {
        return ['rate' => 'decimal:6', 'effective_from' => 'date', 'effective_to' => 'date'];
    }

    public function taxCode(): BelongsTo
    {
        return $this->belongsTo(TaxCode::class);
    }
}
