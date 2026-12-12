<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
class SupplierGroup extends Model { protected $fillable=['code','name','is_active']; protected function casts(): array { return ['is_active'=>'boolean']; } public function suppliers(): HasMany { return $this->hasMany(Supplier::class); } }