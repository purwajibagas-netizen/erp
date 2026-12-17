<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class StockDisposal extends Model {
 protected $fillable=['document_no','branch_id','warehouse_id','disposal_date','status','notes','requested_by','submitted_by','submitted_at','approved_by','approved_at','posted_by','posted_at'];
 protected function casts(): array { return ['disposal_date'=>'date','submitted_at'=>'datetime','approved_at'=>'datetime','posted_at'=>'datetime']; }
 public function warehouse(): BelongsTo { return $this->belongsTo(Warehouse::class); }
 public function requester(): BelongsTo { return $this->belongsTo(User::class,'requested_by'); }
 public function approver(): BelongsTo { return $this->belongsTo(User::class,'approved_by'); }
 public function items(): HasMany { return $this->hasMany(StockDisposalItem::class); }
 public function events(): HasMany { return $this->hasMany(StockDisposalEvent::class); }
}
