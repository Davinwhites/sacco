<?php

namespace App\Models;

use App\Models\Scopes\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class ApprovalRequest extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'type',
        'subject_type',
        'subject_id',
        'amount',
        'status',
        'requested_by',
        'decided_by',
        'decision_reason',
        'decided_at',
        'idempotency_key',
        'business_date',
        'request_reason',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'business_date' => 'date',
            'decided_at' => 'datetime',
        ];
    }
}
