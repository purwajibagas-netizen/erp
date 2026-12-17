<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class SupplierCreditNoteReturn extends Model { protected static function booted():void{$guard=static function(self $row):void{if($row->creditNote()->where('status','posted')->exists())throw new \LogicException('Return references of posted Supplier Credit Notes are immutable.');};static::updating($guard);static::deleting($guard);} protected $fillable=['supplier_credit_note_id','purchase_return_id','credited_amount']; protected function casts():array{return ['credited_amount'=>'decimal:4'];} public function creditNote():BelongsTo{return $this->belongsTo(SupplierCreditNote::class,'supplier_credit_note_id');} public function purchaseReturn():BelongsTo{return $this->belongsTo(PurchaseReturn::class);} }
