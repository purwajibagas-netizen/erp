<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MatchDispute extends Model
{
    protected $fillable = ['purchase_invoice_id', 'match_allocation_id', 'reason_code', 'variance_detail', 'status', 'resolved_by', 'resolved_at'];

    protected function casts(): array
    {
        return ['variance_detail' => 'array', 'resolved_at' => 'datetime'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoice::class, 'purchase_invoice_id');
    }

    public function allocation(): BelongsTo
    {
        return $this->belongsTo(ThreeWayMatchAllocation::class, 'match_allocation_id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(MatchDisputeEvent::class, 'match_dispute_id')->orderBy('occurred_at')->orderBy('id');
    }
}
