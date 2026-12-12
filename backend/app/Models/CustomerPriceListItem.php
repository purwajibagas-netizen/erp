<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class CustomerPriceListItem extends Model { protected $fillable=['price_list_id','product_id','variant_id','unit_id','min_qty','unit_price','discount_rate']; protected function casts(): array { return ['min_qty'=>'decimal:6','unit_price'=>'decimal:6','discount_rate'=>'decimal:6']; } public function priceList(): BelongsTo { return $this->belongsTo(CustomerPriceList::class,'price_list_id'); } public function product(): BelongsTo { return $this->belongsTo(Product::class); } public function variant(): BelongsTo { return $this->belongsTo(ProductVariant::class); } public function unit(): BelongsTo { return $this->belongsTo(Unit::class); } }