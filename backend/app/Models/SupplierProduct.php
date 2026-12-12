<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class SupplierProduct extends Model { protected $fillable=['supplier_id','product_id','supplier_sku','last_price','lead_time_days','min_order_qty','is_preferred']; protected function casts(): array { return ['last_price'=>'decimal:4','min_order_qty'=>'decimal:6','lead_time_days'=>'integer','is_preferred'=>'boolean']; } public function supplier(): BelongsTo { return $this->belongsTo(Supplier::class); } public function product(): BelongsTo { return $this->belongsTo(Product::class); } }