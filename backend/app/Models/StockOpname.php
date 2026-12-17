<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockOpname extends Model
{
    protected $fillable = ['document_no', 'branch_id', 'warehouse_id', 'count_date', 'status', 'freeze_policy', 'notes', 'created_by', 'submitted_by', 'submitted_at', 'approved_by', 'approved_at', 'posted_at'];
    protected function casts(): array { return ['count_date' => 'date', 'submitted_at' => 'datetime', 'approved_at' => 'datetime', 'posted_at' => 'datetime']; }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function warehouse(): BelongsTo { return $this->belongsTo(Warehouse::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function items(): HasMany { return $this->hasMany(StockOpnameItem::class, 'opname_id'); }
}
