<?php

declare(strict_types=1);

namespace App\Support\Modules;

use App\Models\UiExtensionSetting;
use App\Support\Tenancy\TenantContext;

class UiExtensionSettings
{
    /** @var array<string, UiExtensionSetting>|null */
    private ?array $settings = null;

    /**
     * @return array<string, UiExtensionSetting>
     */
    public function current(): array
    {
        if (TenantContext::current() === null) {
            return [];
        }

        return $this->settings ??= UiExtensionSetting::query()
            ->orderBy('id')
            ->get()
            ->keyBy('extension_id')
            ->all();
    }
}
