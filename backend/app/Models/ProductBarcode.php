<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class ProductBarcode extends Model {
 protected $fillable=['product_id','variant_id','unit_id','barcode','is_primary'];
 protected function casts(): array { return ['is_primary'=>'boolean']; }
 public function product(): BelongsTo { return $this->belongsTo(Product::class); }
 public function variant(): BelongsTo { return $this->belongsTo(ProductVariant::class); }
 public function unit(): BelongsTo { return $this->belongsTo(Unit::class); }
}