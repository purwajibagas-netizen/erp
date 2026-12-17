<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class SupplierCreditBalance extends Model { protected $fillable=['supplier_id','currency_id','balance_amount']; protected function casts():array{return ['balance_amount'=>'decimal:4'];} public function supplier():BelongsTo{return $this->belongsTo(Supplier::class);} public function currency():BelongsTo{return $this->belongsTo(Currency::class); } public function creditNotes(){return $this->hasMany(SupplierCreditNote::class,'supplier_id','supplier_id');} }
