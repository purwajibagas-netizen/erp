<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationComparisonOffer extends Model
{
    protected $fillable = [
        'quotation_comparison_line_id', 'supplier_quotation_item_id', 'supplier_quotation_id',
        'supplier_id', 'currency_code', 'exchange_rate', 'unit_price', 'line_total',
        'base_unit_price', 'base_line_total', 'lead_time_days', 'valid_until',
    ];

    protected function casts(): array
    {
        return [
            'exchange_rate' => 'decimal:8', 'unit_price' => 'decimal:4',
            'line_total' => 'decimal:4', 'base_unit_price' => 'decimal:4',
            'base_line_total' => 'decimal:4', 'valid_until' => 'date',
            'lead_time_days' => 'integer',
        ];
    }

    public function comparisonLine(): BelongsTo { return $this->belongsTo(QuotationComparisonLine::class, 'quotation_comparison_line_id'); }
    public function quotationItem(): BelongsTo { return $this->belongsTo(SupplierQuotationItem::class, 'supplier_quotation_item_id'); }
    public function quotation(): BelongsTo { return $this->belongsTo(SupplierQuotation::class, 'supplier_quotation_id'); }
    public function supplier(): BelongsTo { return $this->belongsTo(Supplier::class); }
}
