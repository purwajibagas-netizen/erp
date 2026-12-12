<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
class PurchaseInvoice extends Model {
 protected $fillable=['document_no','branch_id','supplier_id','supplier_invoice_no','invoice_date','due_date','currency_id','exchange_rate','status','subtotal','tax_total','grand_total','matching_status','journal_entry_id'];
 protected function casts(): array { return ['invoice_date'=>'date','due_date'=>'date','exchange_rate'=>'decimal:8','subtotal'=>'decimal:4','tax_total'=>'decimal:4','grand_total'=>'decimal:4']; }
 public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
 public function supplier(): BelongsTo { return $this->belongsTo(Supplier::class); }
 public function currency(): BelongsTo { return $this->belongsTo(Currency::class); }
 public function paymentAllocations(): HasMany { return $this->hasMany(SupplierPaymentAllocation::class); }\n public function items(): HasMany { return $this->hasMany(PurchaseInvoiceItem::class); }
 public function matchDisputes(): HasMany { return $this->hasMany(MatchDispute::class); }
 public function matchAllocations(): HasManyThrough { return $this->hasManyThrough(ThreeWayMatchAllocation::class, PurchaseInvoiceItem::class, 'purchase_invoice_id', 'purchase_invoice_item_id', 'id', 'id'); }
}
