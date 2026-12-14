<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierQuotationItem extends Model
{
    protected $fillable = [
        'supplier_quotation_id', 'rfq_item_id', 'line_no', 'qty', 'unit_price',
        'line_total', 'base_unit_price', 'base_line_total', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:6',
            'unit_price' => 'decimal:4',
            'line_total' => 'decimal:4',
            'base_unit_price' => 'decimal:4',
            'base_line_total' => 'decimal:4',
        ];
    }

    public function rfqItem(): BelongsTo { return $this->belongsTo(RfqItem::class); }
    public function quotation(): BelongsTo { return $this->belongsTo(SupplierQuotation::class, 'supplier_quotation_id'); }
}
