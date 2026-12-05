<?php

namespace Database\Factories;

use App\Models\MemberCustomField;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<MemberCustomField>
 */
class MemberCustomFieldFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::query()->where('code', 'ASIFIWE')->value('id'),
            'key' => Str::slug(fake()->unique()->words(2, true)),
            'label' => fake()->words(2, true),
            'type' => 'text',
            'is_required' => false,
            'options' => null,
            'is_active' => true,
            'sort_order' => fake()->numberBetween(0, 100),
        ];
    }
}
