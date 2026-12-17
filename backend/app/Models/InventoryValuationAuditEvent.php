<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class InventoryValuationAuditEvent extends Model
{
    public $timestamps = false;

    protected $fillable = ['purchase_invoice_id', 'actor_id', 'event_type', 'resolved_allocations', 'pending_allocations', 'occurred_at'];

    protected function casts(): array
    {
        return ['pending_allocations' => 'array', 'resolved_allocations' => 'integer', 'occurred_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Inventory valuation audit events are immutable.'));
        static::deleting(fn () => throw new LogicException('Inventory valuation audit events are immutable.'));
    }

    public function invoice(): BelongsTo { return $this->belongsTo(PurchaseInvoice::class, 'purchase_invoice_id'); }
    public function actor(): BelongsTo { return $this->belongsTo(User::class, 'actor_id'); }
}