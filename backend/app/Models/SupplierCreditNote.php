<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class SupplierCreditNote extends Model
{
    protected static function booted(): void
    {
        static::updating(static function(self $note):void { if($note->getOriginal('status')==='posted') throw new LogicException('Posted Supplier Credit Notes are immutable.'); });
        static::deleting(static function(self $note):void { if($note->status==='posted') throw new LogicException('Posted Supplier Credit Notes cannot be deleted.'); });
    }
    protected $fillable=['document_no','supplier_id','branch_id','purchase_invoice_id','currency_id','credit_date','status','origin_type','reason_code','description','evidence','amount','standalone_amount','allocated_amount','credit_balance_amount','journal_entry_id','requested_by','approved_by','approved_at','posted_at'];
    protected function casts():array{return ['credit_date'=>'date','evidence'=>'array','amount'=>'decimal:4','standalone_amount'=>'decimal:4','allocated_amount'=>'decimal:4','credit_balance_amount'=>'decimal:4','approved_at'=>'datetime','posted_at'=>'datetime'];}
    public function supplier():BelongsTo{return $this->belongsTo(Supplier::class);}
    public function branch():BelongsTo{return $this->belongsTo(Branch::class);}
    public function invoice():BelongsTo{return $this->belongsTo(PurchaseInvoice::class,'purchase_invoice_id');}
    public function currency():BelongsTo{return $this->belongsTo(Currency::class);}
    public function requester():BelongsTo{return $this->belongsTo(User::class,'requested_by');}
    public function approver():BelongsTo{return $this->belongsTo(User::class,'approved_by');}
    public function returnReferences():HasMany{return $this->hasMany(SupplierCreditNoteReturn::class);}
    public function allocations():HasMany{return $this->hasMany(SupplierCreditNoteAllocation::class);}
    public function journalEntry():BelongsTo{return $this->belongsTo(JournalEntry::class,'journal_entry_id');}
}
