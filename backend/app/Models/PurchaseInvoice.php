<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class PurchaseInvoice extends Model {
    protected $fillable = ['document_no','branch_id','supplier_id','supplier_invoice_no','invoice_date','due_date','currency_id','exchange_rate','status','matching_status','subtotal','tax_total','grand_total','posted_at','journal_entry_id','created_by'];
    protected function casts(): array { return ['invoice_date'=>'date','due_date'=>'date','exchange_rate'=>'decimal:8','subtotal'=>'decimal:4','tax_total'=>'decimal:4','grand_total'=>'decimal:4','posted_at'=>'datetime']; }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function supplier(): BelongsTo { return $this->belongsTo(Supplier::class); }
    public function currency(): BelongsTo { return $this->belongsTo(Currency::class); }
    public function items(): HasMany { return $this->hasMany(PurchaseInvoiceItem::class)->orderBy('line_no'); }
    public function disputes(): HasMany { return $this->hasMany(MatchDispute::class); }
}
