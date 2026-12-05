<?php

namespace App\Models;

use App\Models\Scopes\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SavingsTransaction extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'reference',
        'idempotency_key',
        'savings_account_id',
        'type',
        'amount',
        'currency',
        'business_date',
        'journal_entry_id',
        'reversal_of_id',
        'reason',
        'created_by',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'business_date' => 'date'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(SavingsAccount::class, 'savings_account_id');
    }
}
