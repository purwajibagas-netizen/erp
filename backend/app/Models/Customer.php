<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class Customer extends Model { protected $fillable=['code','name','customer_group_id','tax_number','billing_address','shipping_address','email','phone','credit_limit','payment_terms_days','is_active']; protected function casts(): array { return ['credit_limit'=>'decimal:4','is_active'=>'boolean']; } public function group(): BelongsTo { return $this->belongsTo(CustomerGroup::class,'customer_group_id'); } }