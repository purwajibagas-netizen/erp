<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StockDisposalEvent extends Model {
 public $timestamps=false;
 protected $fillable=['stock_disposal_id','stock_disposal_item_id','event_type','actor_id','metadata','occurred_at'];
 protected function casts(): array { return ['metadata'=>'array','occurred_at'=>'datetime']; }
 protected static function booted(): void { static::updating(fn()=>throw new \LogicException('Stock disposal events are immutable.')); static::deleting(fn()=>throw new \LogicException('Stock disposal events cannot be deleted.')); }
}
