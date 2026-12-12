<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CashBankAccount extends Model
{
    protected $fillable = ['branch_id', 'code', 'name', 'account_type', 'currency_id', 'gl_account_id', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function currency(): BelongsTo { return $this->belongsTo(Currency::class); }
    public function glAccount(): BelongsTo { return $this->belongsTo(ChartOfAccount::class, 'gl_account_id'); }
    public function transactions(): HasMany { return $this->hasMany(CashBankTransaction::class, 'account_id'); }
}
