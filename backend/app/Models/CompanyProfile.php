<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyProfile extends Model
{
    protected $table = 'company_profile';

    protected $fillable = [
        'legal_name',
        'trade_name',
        'tax_number',
        'base_currency_id',
        'address',
        'phone',
        'email',
        'logo_path',
        'timezone',
        'fiscal_year_start_month',
    ];

    protected function casts(): array
    {
        return ['fiscal_year_start_month' => 'integer'];
    }

    public function baseCurrency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'base_currency_id');
    }

    protected static function booted(): void
    {
        static::creating(function (self $profile): void {
            $profile->singleton_key = 1;
        });
    }
}
