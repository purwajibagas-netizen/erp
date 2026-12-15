<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockOpname extends Model
{
    protected $fillable = [
        'opname_no', 'branch_id', 'warehouse_id', 'count_mode', 'status',
        'cutoff_at', 'started_at', 'completed_at', 'approved_at', 'posted_at',
        'closed_at', 'created_by', 'approved_by', 'posted_by', 'closed_by', 'posting_uuid',
        'notes', 'cancellation_reason',
    ];

    protected function casts(): array
    {
        return [
            'branch_id' => 'integer',
            'warehouse_id' => 'integer',
            'cutoff_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'approved_at' => 'datetime',
            'posted_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function warehouse(): BelongsTo { return $this->belongsTo(Warehouse::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function approver(): BelongsTo { return $this->belongsTo(User::class, 'approved_by'); }
    public function poster(): BelongsTo { return $this->belongsTo(User::class, 'posted_by'); }
    public function closer(): BelongsTo { return $this->belongsTo(User::class, 'closed_by'); }
    public function items(): HasMany { return $this->hasMany(StockOpnameItem::class); }
}
