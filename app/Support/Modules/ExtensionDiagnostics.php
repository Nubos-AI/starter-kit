<?php

declare(strict_types=1);

namespace App\Support\Modules;

use App\Contracts\Modules\UiModuleInterface;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class ExtensionDiagnostics
{
    private string $platformPackage = 'php';

    /** @var list<string> */
    private array $platformPrefixes = ['ext-', 'lib-', 'composer-'];

    private readonly UiExtensionContributions $contributions;

    /**
     * @param  iterable<UiModuleInterface>  $uiModules
     */
    public function __construct(
        private readonly ModuleCatalog $catalog,
        private readonly Repository $config,
        private readonly UiExtensionPoints $points,
        private readonly iterable $uiModules = [],
    ) {
        $this->contributions = new UiExtensionContributions($catalog, $config);
    }

    /**
     * @return list<string>
     */
    public function problems(): array
    {
        return [
            ...$this->duplicateIds(),
            ...$this->unknownPoints(),
            ...$this->missingLabels(),
            ...$this->missingDependencies(),
            ...$this->duplicateSharedProps(),
        ];
    }

    /**
     * @return list<string>
     */
    private function duplicateIds(): array
    {
        $origins = [];
        $problems = [];

        foreach ($this->contributions() as [$module, $extension]) {
            $id = (string) ($extension['id'] ?? '');

            if (isset($origins[$id])) {
                $problems[] = "Duplicate extension id [{$id}] in {$origins[$id]} and {$module}.";

                continue;
            }

            $origins[$id] = $module;
        }

        return $problems;
    }

    /**
     * @return list<string>
     */
    private function unknownPoints(): array
    {
        $problems = [];

        foreach ($this->contributions() as [$module, $extension]) {
            $point = (string) ($extension['point'] ?? '');

            if ($this->points->find($point) === null) {
                $problems[] = "Extension [{$extension['id']}] of {$module} targets the unknown point [{$point}].";
            }
        }

        return $problems;
    }

    /**
     * @return list<string>
     */
    private function missingLabels(): array
    {
        $problems = [];

        foreach ($this->points->declarations() as $declaration) {
            $problem = $this->labelProblem($declaration['label']);

            if ($problem !== null) {
                $problems[] = "Point [{$declaration['name']}] of {$declaration['origin']} {$problem}.";
            }
        }

        foreach ($this->contributions() as [$module, $extension]) {
            $label = $extension['label'] ?? null;
            $problem = $this->labelProblem(is_string($label) && $label !== '' ? $label : null);

            if ($problem !== null) {
                $problems[] = "Extension [{$extension['id']}] of {$module} {$problem}.";
            }
        }

        return $problems;
    }

    private function labelProblem(?string $label): ?string
    {
        if ($label === null) {
            return 'has no label';
        }

        return $this->points->isTranslated($label) ? null : "has the untranslated label [{$label}]";
    }

    /**
     * @return list<string>
     */
    private function missingDependencies(): array
    {
        $problems = [];

        foreach ($this->catalog->all() as $module) {
            if (($this->catalog->manifest($module)['extensions'] ?? []) === []) {
                continue;
            }

            foreach ($this->catalog->requirements($module) as $dependency) {
                if ($this->isPlatformRequirement($dependency) || $this->catalog->isInstalled($dependency)) {
                    continue;
                }

                $problems[] = "Module {$module} contributes extensions but its dependency {$dependency} is not installed.";
            }
        }

        return $problems;
    }

    /**
     * @return list<string>
     */
    private function duplicateSharedProps(): array
    {
        $origins = array_fill_keys(UiModuleRegistry::$coreSharedProps, UiExtensionPoints::$coreOrigin);
        $problems = [];

        foreach ($this->uiModules as $module) {
            try {
                $keys = array_keys($module->share(Request::create('/')));
            } catch (Throwable $exception) {
                $type = $exception::class;
                Log::warning('The shared props of a UI module could not be inspected.', ['module' => $module->key(), 'exception' => $type]);
                $problems[] = "The shared props of {$module->key()} could not be inspected ({$type}).";

                continue;
            }

            foreach ($keys as $key) {
                if (isset($origins[$key])) {
                    $problems[] = "Duplicate shared prop [{$key}] from {$origins[$key]} and {$module->key()}.";

                    continue;
                }

                $origins[$key] = $module->key();
            }
        }

        return $problems;
    }

    /**
     * @return list<array{0: string, 1: array<string, mixed>}>
     */
    private function contributions(): array
    {
        return $this->contributions->of($this->catalog->all());
    }

    private function isPlatformRequirement(string $dependency): bool
    {
        return $dependency === $this->platformPackage || Str::startsWith($dependency, $this->platformPrefixes);
    }
}
