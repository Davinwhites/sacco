<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tenant extends Model
{
    protected $fillable = [
        'code',
        'name',
        'legal_name',
        'location',
        'address',
        'phone',
        'email',
        'privacy_contact',
        'currency',
        'cash_account_code',
        'member_savings_account_code',
        'loan_receivable_account_code',
        'interest_income_account_code',
        'penalties_income_account_code',
        'processing_fee_income_account_code',
        'share_price',
        'share_capital_account_code',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'share_price' => 'decimal:2',
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
