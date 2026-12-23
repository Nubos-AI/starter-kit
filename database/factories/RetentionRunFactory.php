<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Retention\RetentionMode;
use App\Models\RetentionRun;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RetentionRun>
 */
class RetentionRunFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'category' => fake()->slug(2),
            'is_dry_run' => true,
            'mode' => fake()->randomElement(RetentionMode::cases()),
            'matched_count' => 0,
            'held_count' => 0,
            'processed_count' => 0,
            'failed_count' => 0,
            'cutoff_at' => now()->subYear(),
            'started_at' => now(),
            'finished_at' => now(),
        ];
    }
}
