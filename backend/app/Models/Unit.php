<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Unit extends Model {
 protected $fillable=['code','name','unit_type','decimal_places','is_active'];
 protected function casts(): array { return ['decimal_places'=>'integer','is_active'=>'boolean']; }
 public function conversionsFrom(): HasMany { return $this->hasMany(UnitConversion::class,'from_unit_id'); }
 public function conversionsTo(): HasMany { return $this->hasMany(UnitConversion::class,'to_unit_id'); }
}