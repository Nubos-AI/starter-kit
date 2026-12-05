<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Tenant;
use App\Models\UiExtensionSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UiExtensionSetting>
 */
class UiExtensionSettingFactory extends Factory
{
    public function definition(): array
    {
        $slug = fake()->unique()->slug(2);

        return [
            'tenant_id' => Tenant::factory(),
            'extension_id' => "nubos/{$slug}.section",
            'is_enabled' => true,
            'position' => null,
            'role_ids' => null,
        ];
    }

    public function disabled(): static
    {
        return $this->state(['is_enabled' => false]);
    }
}
