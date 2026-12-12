<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class SalesInvoice extends Model {
 protected $fillable=['document_no','branch_id','customer_id','invoice_date','due_date','currency_id','exchange_rate','status','subtotal','discount_total','tax_total','grand_total','posted_at','journal_entry_id'];
 protected function casts(): array { return ['invoice_date'=>'date','due_date'=>'date','exchange_rate'=>'decimal:8','subtotal'=>'decimal:4','discount_total'=>'decimal:4','tax_total'=>'decimal:4','grand_total'=>'decimal:4','posted_at'=>'datetime']; }
 public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
 public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
 public function currency(): BelongsTo { return $this->belongsTo(Currency::class); }
 public function paymentAllocations(): HasMany { return $this->hasMany(CustomerReceiptAllocation::class); }\n public function items(): HasMany { return $this->hasMany(SalesInvoiceItem::class); }
 public function journalEntry(): BelongsTo { return $this->belongsTo(JournalEntry::class); }
}