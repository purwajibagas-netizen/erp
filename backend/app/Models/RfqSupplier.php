<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RfqSupplier extends Model
{
    protected $fillable = ['rfq_id', 'supplier_id', 'invitation_status', 'response_due_at'];

    protected function casts(): array
    {
        return ['response_due_at' => 'datetime'];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }
}
