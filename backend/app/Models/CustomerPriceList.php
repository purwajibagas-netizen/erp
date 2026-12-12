<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class CustomerPriceList extends Model { protected $fillable=['code','name','currency_id','valid_from','valid_until','is_active']; protected function casts(): array { return ['valid_from'=>'date','valid_until'=>'date','is_active'=>'boolean']; } public function currency(): BelongsTo { return $this->belongsTo(Currency::class); } public function items(): HasMany { return $this->hasMany(CustomerPriceListItem::class,'price_list_id'); } }