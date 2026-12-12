<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ProductUomConversion extends Model {
 protected $fillable=['product_id','from_unit_id','to_unit_id','factor','effective_from','effective_until'];
}