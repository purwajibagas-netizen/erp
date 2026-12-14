<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccountPostingMappingLeg extends Model
{
    protected $fillable = ['mapping_version_id', 'line_no', 'side', 'account_id', 'description'];

    public function mappingVersion(): BelongsTo
    {
        return $this->belongsTo(AccountPostingMappingVersion::class, 'mapping_version_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'account_id');
    }
}