<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Retention\RetentionMode;
use App\Models\RetentionRule;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RetentionRule>
 */
class RetentionRuleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'approved_by' => null,
            'category' => fake()->unique()->slug(2),
            'is_enabled' => false,
            'mode' => fake()->randomElement(RetentionMode::cases()),
            'retain_days' => fake()->numberBetween(30, 3650),
            'legal_basis' => null,
            'approved_at' => null,
        ];
    }
}
