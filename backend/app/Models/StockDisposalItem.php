<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class StockDisposalItem extends Model {
 protected $fillable=['stock_disposal_id','stock_dimension_id','disposal_quantity','damaged_quantity_snapshot','reason','evidence','inspected_by','inspected_at','inspection_outcome','inspection_notes','inspection_evidence'];
 protected function casts(): array { return ['disposal_quantity'=>'decimal:6','damaged_quantity_snapshot'=>'decimal:6','evidence'=>'array','inspected_at'=>'datetime','inspection_evidence'=>'array']; }
 public function disposal(): BelongsTo { return $this->belongsTo(StockDisposal::class,'stock_disposal_id'); }
 public function dimension(): BelongsTo { return $this->belongsTo(StockDimension::class,'stock_dimension_id'); }
 public function inspector(): BelongsTo { return $this->belongsTo(User::class,'inspected_by'); }
}
