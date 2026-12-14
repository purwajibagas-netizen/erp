<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationComparisonPurchaseOrder extends Model
{
    protected $fillable = ['quotation_comparison_id', 'supplier_id', 'purchase_order_id'];

    public function comparison(): BelongsTo
    {
        return $this->belongsTo(QuotationComparison::class, 'quotation_comparison_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }
}
