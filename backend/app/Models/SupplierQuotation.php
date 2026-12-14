<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupplierQuotation extends Model
{
    protected $fillable = [
        'document_no', 'rfq_id', 'rfq_supplier_id', 'supplier_id', 'currency_id',
        'exchange_rate', 'quotation_date', 'valid_until', 'lead_time_days',
        'supplier_reference', 'status', 'subtotal', 'base_subtotal', 'notes',
        'recorded_by', 'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'quotation_date' => 'date',
            'valid_until' => 'date',
            'submitted_at' => 'datetime',
            'exchange_rate' => 'decimal:8',
            'subtotal' => 'decimal:4',
            'base_subtotal' => 'decimal:4',
            'lead_time_days' => 'integer',
        ];
    }

    public function rfq(): BelongsTo { return $this->belongsTo(Rfq::class); }
    public function rfqSupplier(): BelongsTo { return $this->belongsTo(RfqSupplier::class); }
    public function supplier(): BelongsTo { return $this->belongsTo(Supplier::class); }
    public function currency(): BelongsTo { return $this->belongsTo(Currency::class); }
    public function recorder(): BelongsTo { return $this->belongsTo(User::class, 'recorded_by'); }
    public function items(): HasMany { return $this->hasMany(SupplierQuotationItem::class)->orderBy('line_no'); }
}
