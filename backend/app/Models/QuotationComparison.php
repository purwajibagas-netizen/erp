<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuotationComparison extends Model
{
    protected $fillable = ['document_no', 'rfq_id', 'status', 'notes', 'created_by', 'awarded_at', 'awarded_by'];

    protected function casts(): array
    {
        return ['awarded_at' => 'datetime'];
    }

    public function rfq(): BelongsTo { return $this->belongsTo(Rfq::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function awarder(): BelongsTo { return $this->belongsTo(User::class, 'awarded_by'); }
    public function lines(): HasMany { return $this->hasMany(QuotationComparisonLine::class)->orderBy('line_no'); }
    public function purchaseOrderLinks(): HasMany { return $this->hasMany(QuotationComparisonPurchaseOrder::class); }
}
