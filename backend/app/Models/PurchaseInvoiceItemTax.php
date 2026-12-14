<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;

class PurchaseInvoiceItemTax extends Model
{
    protected $fillable = [
        'purchase_invoice_item_id', 'tax_code_id', 'tax_code_snapshot', 'tax_name_snapshot',
        'tax_type_snapshot', 'tax_rate_snapshot', 'taxable_base', 'tax_amount',
        'recoverability_snapshot', 'application_scope_snapshot', 'calculation_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'tax_rate_snapshot' => 'decimal:6',
            'taxable_base' => 'decimal:4',
            'tax_amount' => 'decimal:4',
            'calculation_snapshot' => 'array',
        ];
    }

    public function invoiceItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoiceItem::class, 'purchase_invoice_item_id');
    }
}
