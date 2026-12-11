<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ProductBarcode extends Model {
 protected $fillable=['product_id','variant_id','unit_id','barcode','is_primary'];
 protected function casts(): array { return ['is_primary'=>'boolean']; }
}