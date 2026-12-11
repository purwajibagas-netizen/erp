<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockTransfer extends Model
{
    protected $fillable = ['document_no', 'source_warehouse_id', 'destination_warehouse_id', 'status', 'created_by', 'dispatched_by', 'received_by', 'dispatched_at', 'received_at'];

    protected function casts(): array
    {
        return ['source_warehouse_id' => 'integer', 'destination_warehouse_id' => 'integer', 'created_by' => 'integer', 'dispatched_by' => 'integer', 'received_by' => 'integer', 'dispatched_at' => 'datetime', 'received_at' => 'datetime'];
    }

    public function sourceWarehouse(): BelongsTo { return $this->belongsTo(Warehouse::class, 'source_warehouse_id'); }
    public function destinationWarehouse(): BelongsTo { return $this->belongsTo(Warehouse::class, 'destination_warehouse_id'); }
    public function items(): HasMany { return $this->hasMany(StockTransferLine::class); }
}
