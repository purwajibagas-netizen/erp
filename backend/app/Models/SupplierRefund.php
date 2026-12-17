<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
class SupplierRefund extends Model {protected static function booted():void{$guard=static function(self $r):void{if($r->getOriginal('status')==='processed')throw new LogicException('Processed supplier refunds are immutable.');};static::updating($guard);static::deleting(static function(self $r):void{if($r->status==='processed')throw new LogicException('Processed supplier refunds cannot be deleted.');});}protected $fillable=['document_no','supplier_id','branch_id','currency_id','bank_account_id','amount','status','reference_no','reason','evidence','requested_by','approved_by','approved_at','processed_by','processed_at','journal_entry_id'];protected function casts():array{return ['amount'=>'decimal:4','evidence'=>'array','approved_at'=>'datetime','processed_at'=>'datetime'];}public function supplier():BelongsTo{return $this->belongsTo(Supplier::class);}public function bankAccount():BelongsTo{return $this->belongsTo(ChartOfAccount::class,'bank_account_id');}public function journalEntry():BelongsTo{return $this->belongsTo(JournalEntry::class);}}
