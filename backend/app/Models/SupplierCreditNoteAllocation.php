<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
class SupplierCreditNoteAllocation extends Model { protected static function booted():void{$guard=static function(self $row):void{if($row->creditNote()->where('status','posted')->exists())throw new LogicException('Allocations of posted Supplier Credit Notes are immutable.');};static::updating($guard);static::deleting($guard);} protected $fillable=['supplier_credit_note_id','ap_open_item_id','allocated_amount']; protected function casts():array{return ['allocated_amount'=>'decimal:4'];} public function creditNote():BelongsTo{return $this->belongsTo(SupplierCreditNote::class,'supplier_credit_note_id');} public function openItem():BelongsTo{return $this->belongsTo(ApOpenItem::class,'ap_open_item_id');} }
