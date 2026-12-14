<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuotationComparisonLine extends Model
{
    protected $fillable = ['quotation_comparison_id', 'rfq_item_id', 'line_no', 'awarded_quotation_item_id'];

    public function comparison(): BelongsTo { return $this->belongsTo(QuotationComparison::class, 'quotation_comparison_id'); }
    public function rfqItem(): BelongsTo { return $this->belongsTo(RfqItem::class); }
    public function awardedQuotationItem(): BelongsTo { return $this->belongsTo(SupplierQuotationItem::class, 'awarded_quotation_item_id'); }
    public function offers(): HasMany { return $this->hasMany(QuotationComparisonOffer::class, 'quotation_comparison_line_id')->orderBy('base_line_total'); }
}
