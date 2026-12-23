<?php

declare(strict_types=1);

namespace App\Support\Modules;

use Illuminate\Contracts\Config\Repository;

class UiExtensionContributions
{
    public function __construct(
        private readonly ModuleCatalog $catalog,
        private readonly Repository $config,
    ) {}

    /**
     * @param  list<string>  $modules
     * @return list<array{0: string, 1: array<string, mixed>}>
     */
    public function of(array $modules): array
    {
        $contributions = [];

        foreach ($modules as $module) {
            /** @var list<array<string, mixed>> $extensions */
            $extensions = $this->catalog->manifest($module)['extensions'] ?? [];

            foreach ($extensions as $extension) {
                if ($this->hasRequiredModule($extension)) {
                    $contributions[] = [$module, $extension];
                }
            }
        }

        /** @var list<array<string, mixed>> $application */
        $application = $this->config->get('modules.app_extensions', []);

        foreach ($application as $extension) {
            $contributions[] = [UiModuleRegistry::$applicationModule, $extension];
        }

        return $contributions;
    }

    /**
     * @param  array<string, mixed>  $extension
     */
    private function hasRequiredModule(array $extension): bool
    {
        return !is_string($extension['requires'] ?? null) || $this->catalog->has($extension['requires']);
    }
}
