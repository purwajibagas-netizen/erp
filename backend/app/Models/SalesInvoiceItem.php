<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class SalesInvoiceItem extends Model {
 protected $fillable=['sales_invoice_id','line_no','product_id','variant_id','description','qty','unit_id','unit_price','discount','tax_code_id','line_total'];
 protected function casts(): array { return ['qty'=>'decimal:6','unit_price'=>'decimal:4','discount'=>'decimal:4','line_total'=>'decimal:4']; }
 public function invoice(): BelongsTo { return $this->belongsTo(SalesInvoice::class,'sales_invoice_id'); }
 public function product(): BelongsTo { return $this->belongsTo(Product::class); }
 public function sourceAllocations(): HasMany { return $this->hasMany(InvoiceSourceAllocation::class); }
}