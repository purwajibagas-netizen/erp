<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExchangeRate extends Model
{
    protected $fillable = [
        'from_currency_id',
        'to_currency_id',
        'effective_date',
        'rate',
        'source',
    ];

    protected function casts(): array
    {
        return [
            'from_currency_id' => 'integer',
            'to_currency_id' => 'integer',
            'effective_date' => 'date',
            'rate' => 'decimal:8',
        ];
    }

    public function fromCurrency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'from_currency_id');
    }

    public function toCurrency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'to_currency_id');
    }
}
