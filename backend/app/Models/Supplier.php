<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class Supplier extends Model { protected $fillable=['code','name','supplier_group_id','tax_number','address','email','phone','payment_terms_days','is_active']; protected function casts(): array { return ['is_active'=>'boolean']; } public function group(): BelongsTo { return $this->belongsTo(SupplierGroup::class,'supplier_group_id'); } }