<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\HasMany;

class TaxType extends Model
{
    protected $fillable = ['code', 'name', 'category', 'is_withholding', 'is_active'];

    protected function casts(): array
    {
        return ['is_withholding' => 'boolean', 'is_active' => 'boolean'];
    }

    public function taxCodes(): HasMany
    {
        return $this->hasMany(TaxCode::class);
    }
}
