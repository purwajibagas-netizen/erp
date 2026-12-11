<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ProductBatchConfig extends Model {
 protected $fillable=['product_id','require_batch','expiry_required','batch_policy'];
 protected function casts(): array { return ['require_batch'=>'boolean','expiry_required'=>'boolean']; }
}