<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BankStatementImport extends Model
{
    protected $fillable = ['bank_account_id', 'branch_id', 'statement_start_date', 'statement_end_date', 'file_name', 'row_count', 'opening_balance', 'closing_balance', 'closing_snapshot', 'matched_count', 'status', 'created_by', 'closed_at', 'closed_by'];

    protected function casts(): array
    {
        return ['statement_start_date' => 'date', 'statement_end_date' => 'date', 'opening_balance' => 'decimal:4', 'closing_balance' => 'decimal:4', 'closed_at' => 'datetime', 'closing_snapshot' => 'array'];
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'bank_account_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(BankStatementLine::class);
    }
}
