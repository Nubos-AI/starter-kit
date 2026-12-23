<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\RetentionLegalHold;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RetentionLegalHold>
 */
class RetentionLegalHoldFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'placed_by' => null,
            'category' => null,
            'subject_type' => fake()->slug(1),
            'subject_id' => (string) fake()->uuid(),
            'reason' => fake()->sentence(),
            'released_at' => null,
        ];
    }
}
