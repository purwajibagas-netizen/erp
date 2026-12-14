<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseInvoiceItem extends Model
{
    protected $fillable = ['purchase_invoice_id', 'line_no', 'product_id', 'unit_id', 'qty', 'unit_price', 'tax_code_id', 'line_total'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:6', 'unit_price' => 'decimal:4', 'line_total' => 'decimal:4'];
    }

    public function invoice(): BelongsTo { return $this->belongsTo(PurchaseInvoice::class, 'purchase_invoice_id'); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function unit(): BelongsTo { return $this->belongsTo(Unit::class); }
    public function matchAllocations(): HasMany { return $this->hasMany(ThreeWayMatchAllocation::class, 'purchase_invoice_item_id'); }
    public function taxes(): HasMany { return $this->hasMany(PurchaseInvoiceItemTax::class, 'purchase_invoice_item_id'); }
}
