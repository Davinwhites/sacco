<?php

namespace App\Models;

use App\Models\Scopes\BelongsToTenant;
use Database\Factories\MemberCustomFieldFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MemberCustomField extends Model
{
    /** @use HasFactory<MemberCustomFieldFactory> */
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id', 'key', 'label', 'type', 'is_required', 'options', 'is_active', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'options' => 'array',
            'is_active' => 'boolean',
        ];
    }
}
