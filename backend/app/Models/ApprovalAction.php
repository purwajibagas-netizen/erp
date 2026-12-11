<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApprovalAction extends Model
{
    protected $fillable = ['approval_request_id', 'approval_request_step_id', 'actor_id', 'action', 'comment', 'acted_at', 'metadata'];

    protected function casts(): array
    {
        return ['acted_at' => 'datetime', 'metadata' => 'array'];
    }
}
