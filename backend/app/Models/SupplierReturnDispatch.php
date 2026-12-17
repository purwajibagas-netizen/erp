<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupplierReturnDispatch extends Model
{
    protected $fillable = ['document_no', 'purchase_return_id', 'warehouse_id', 'dispatched_at', 'dispatched_by'];

    protected function casts(): array { return ['dispatched_at' => 'datetime']; }

    public function purchaseReturn(): BelongsTo { return $this->belongsTo(PurchaseReturn::class); }
    public function warehouse(): BelongsTo { return $this->belongsTo(Warehouse::class); }
    public function dispatcher(): BelongsTo { return $this->belongsTo(User::class, 'dispatched_by'); }
    public function serials(): HasMany { return $this->hasMany(SupplierReturnDispatchSerial::class); }
}
