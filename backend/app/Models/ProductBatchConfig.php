<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class ProductBatchConfig extends Model {
 protected $fillable=['product_id','require_batch','expiry_required','batch_policy'];
 protected function casts(): array { return ['require_batch'=>'boolean','expiry_required'=>'boolean']; }
 public function product(): BelongsTo { return $this->belongsTo(Product::class); }
}