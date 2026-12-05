<?php

namespace App\Models;

use App\Models\Scopes\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

#[Hidden(['custom_fields'])]
class Member extends Model
{
    use BelongsToTenant;

    protected static function booted(): void
    {
        static::creating(function (self $member): void {
            if (blank($member->member_no)) {
                $member->member_no = 'M-'.Str::ulid();
            }
        });
    }

    protected $fillable = [
        'member_no', 'full_name', 'phone', 'status', 'joined_at', 'national_id_number',
        'occupation', 'location', 'next_of_kin_name', 'next_of_kin_phone',
        'next_of_kin_relationship', 'photo_path', 'custom_fields',
    ];

    public function savingsAccounts(): HasMany
    {
        return $this->hasMany(SavingsAccount::class);
    }

    public function portalUser(): HasOne
    {
        return $this->hasOne(User::class);
    }

    protected function casts(): array
    {
        return [
            'joined_at' => 'date',
            'national_id_number' => 'encrypted',
            'custom_fields' => 'encrypted:array',
        ];
    }
}
