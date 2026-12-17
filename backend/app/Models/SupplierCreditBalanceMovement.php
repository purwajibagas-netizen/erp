<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
class SupplierCreditBalanceMovement extends Model { protected static function booted():void{$guard=static function():void{throw new LogicException('Supplier Credit Balance movements are immutable.');};static::updating($guard);static::deleting($guard);} protected $fillable=['event_id','supplier_credit_balance_id','supplier_credit_note_id','amount_delta','balance_after','created_by','occurred_at']; protected function casts():array{return ['amount_delta'=>'decimal:4','balance_after'=>'decimal:4','occurred_at'=>'datetime'];} public function balance():BelongsTo{return $this->belongsTo(SupplierCreditBalance::class,'supplier_credit_balance_id');} public function creditNote():BelongsTo{return $this->belongsTo(SupplierCreditNote::class,'supplier_credit_note_id');} }
