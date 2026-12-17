<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class SupplierCreditBalanceApplication extends Model {protected $fillable=['document_no','supplier_id','branch_id','currency_id','ap_open_item_id','supplier_credit_note_id','amount','journal_entry_id','created_by','applied_at'];protected function casts():array{return ['amount'=>'decimal:4','applied_at'=>'datetime'];}public function openItem():BelongsTo{return $this->belongsTo(ApOpenItem::class,'ap_open_item_id');}public function creditNote():BelongsTo{return $this->belongsTo(SupplierCreditNote::class,'supplier_credit_note_id');}public function journalEntry():BelongsTo{return $this->belongsTo(JournalEntry::class);}}
