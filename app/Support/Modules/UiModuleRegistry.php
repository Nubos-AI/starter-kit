<?php

declare(strict_types=1);

namespace App\Support\Modules;

use App\Contracts\Modules\ObjectTypeRolesInterface;
use App\Contracts\Modules\UiModuleInterface;
use App\Models\ObjectType;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use LogicException;

class UiModuleRegistry
{
    public static string $applicationModule = 'app';

    /** @var list<string> */
    public static array $coreSharedProps = ['uiModules', 'uiExtensions', 'uiOptions'];

    /** @var array<string, UiModuleInterface> */
    private array $modules = [];

    /** @var list<Closure(string, ?User): bool> */
    private array $filters = [];

    private readonly UiExtensionContributions $contributions;

    /** @param iterable<UiModuleInterface> $modules */
    public function __construct(
        iterable $modules,
        private readonly ModuleRegistry $registry,
        private readonly ModuleCatalog $catalog,
        private readonly Repository $config,
        private readonly UiExtensionSettings $settings,
        private readonly ObjectTypeRolesInterface $objectTypeRoles,
        private readonly ModuleConfiguration $configuration = new ModuleConfiguration,
        private readonly ?ModuleAccess $access = null,
    ) {
        $this->contributions = new UiExtensionContributions($catalog, $config);

        foreach ($modules as $module) {
            if (isset($this->modules[$module->key()])) {
                throw new LogicException("Duplicate UI module [{$module->key()}].");
            }

            $this->modules[$module->key()] = $module;
        }
    }

    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        $user = $request->user();
        $user = $user instanceof User ? $user : null;
        $names = $this->visibleNames($user);
        $shared = array_combine(self::$coreSharedProps, [
            $user === null ? [] : $names,
            $this->extensions($names, $user),
            $user === null ? [] : $this->options($names),
        ]);

        foreach ($this->visibleModules($names) as $module) {
            foreach ($module->share($request) as $key => $value) {
                if (array_key_exists($key, $shared)) {
                    throw new LogicException("Duplicate shared module property [{$key}].");
                }

                $shared[$key] = $value;
            }
        }

        return $shared;
    }

    /**
     * @return array{uiExtensions: list<array<string, mixed>>, objectTypeRoles: list<string>}
     */
    public function objectTypeProps(?User $user, ObjectType $objectType): array
    {
        $roles = $this->objectTypeRoles->rolesOf($objectType);

        return [
            'uiExtensions' => $this->extensions($this->visibleNames($user), $user, $objectType->slug, $roles),
            'objectTypeRoles' => $roles,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function contributions(?User $user): array
    {
        return array_map(
            fn (array $extension): array => [...$extension, 'moduleLabel' => $this->moduleLabel((string) $extension['module'])],
            $this->sorted(array_map(
                static fn (array $extension): array => ['extension' => $extension, 'order' => (int) $extension['order']],
                array_values($this->configured($this->visibleNames($user), $user)),
            )),
        );
    }

    /**
     * @param  array<string, mixed>  $tree
     * @param  array<string, bool>  $permissions
     * @return array<string, mixed>
     */
    public function extendNavigation(array $tree, User $user, array $permissions): array
    {
        $names = $this->visibleNames($user);
        $overrides = [];
        foreach ($this->visibleModules($names) as $module) {
            foreach ($module->navigation($user, $permissions) as $contribution) {
                $target = $contribution['target'];
                $items = $contribution['items'];

                if ($target === 'navigation.overrides') {
                    foreach ($items as $item) {
                        $overrides[$item['key']] = $item;
                    }

                    continue;
                }

                if ($target === 'navigation.main' || $target === 'navigation.configuration') {
                    $section = substr($target, strlen('navigation.'));
                    array_push($tree[$section], ...$items);

                    continue;
                }

                $key = str_starts_with($target, 'navigation.node.') ? substr($target, strlen('navigation.node.')) : '';
                $found = false;
                foreach (['main', 'configuration'] as $section) {
                    $tree[$section] = $this->appendToNode($tree[$section], $key, $items, $found);
                }

                if (!$found) {
                    throw new LogicException("Unknown navigation extension target [{$target}].");
                }
            }
        }

        $customized = $this->customizeNavigation($tree, $overrides, $this->switchedOff($names, 'navigation', $user));
        $customized['main'] = array_values(array_filter(
            array_map(
                fn (mixed $section): mixed => is_array($section) && is_array($section['items'] ?? null) ? [...$section, 'items' => $this->withoutEmptyNodes($section['items'])] : $section,
                $customized['main'],
            ),
            static fn (mixed $section): bool => !is_array($section) || ($section['items'] ?? null) !== [],
        ));
        $customized['configuration'] = $this->withoutEmptyNodes($customized['configuration']);

        return $customized;
    }

    /** @param Closure(string, ?User): bool $filter */
    public function filterUsing(Closure $filter): void
    {
        $this->filters[] = $filter;
    }

    /**
     * @param  list<string>  $names
     * @return array<string, UiModuleInterface>
     */
    private function visibleModules(array $names): array
    {
        return array_intersect_key($this->modules, array_flip([...$names, self::$applicationModule]));
    }

    /** @return list<string> */
    private function visibleNames(?User $user): array
    {
        return array_values(array_filter($this->registry->all(), function (string $name) use ($user): bool {
            if (!$this->catalog->has($name) || !($this->access?->allowsModule($name, null, $user) ?? true)) {
                return false;
            }

            foreach ($this->filters as $filter) {
                if (!$filter($name, $user)) {
                    return false;
                }
            }

            return true;
        }));
    }

    /**
     * @param  list<string>  $names
     * @param  list<string>  $objectTypeRoles
     * @return list<array<string, mixed>>
     */
    private function extensions(array $names, ?User $user, ?string $objectTypeSlug = null, array $objectTypeRoles = []): array
    {
        $settings = $this->settings->current();
        $userRoleIds = null;
        $placed = [];

        foreach ($this->configured($names, $user) as $id => $extension) {
            $setting = $settings[$id] ?? null;

            if ($setting !== null && !$setting->is_enabled) {
                continue;
            }

            if ($setting !== null && ($setting->role_ids ?? []) !== []) {
                $userRoleIds ??= $user === null ? [] : $user->role_ids;

                if (array_intersect($setting->role_ids ?? [], $userRoleIds) === []) {
                    continue;
                }
            }

            if (!$this->isInScope($extension['scope'] ?? null, $objectTypeSlug, $objectTypeRoles)) {
                continue;
            }

            $placed[] = [
                'extension' => $setting?->position === null ? $extension : [...$extension, 'order' => $setting->position],
                'order' => (int) $extension['order'],
            ];
        }

        return $this->sorted($placed);
    }

    /**
     * @param  list<string>  $names
     * @return array<string, array<string, mixed>>
     */
    private function configured(array $names, ?User $user): array
    {
        $extensions = [];
        $switchedOff = $this->switchedOff($names, 'extensions', $user);
        /** @var array<string, array<string, mixed>> $overrides */
        $overrides = $this->config->get('modules.extensions', []);
        foreach ($this->contributions->of($names) as [$name, $extension]) {
            $id = (string) $extension['id'];

            if (in_array($id, $switchedOff, true)) {
                continue;
            }

            if (isset($extensions[$id])) {
                throw new LogicException("Duplicate UI extension [{$id}].");
            }

            $configured = array_replace($extension, $overrides[$id] ?? []);

            if (($configured['enabled'] ?? true) === false) {
                continue;
            }

            $label = $configured['label'] ?? null;

            $extensions[$id] = [
                ...$configured,
                'order' => (int) ($configured['order'] ?? 0),
                'module' => $name,
                'label' => is_string($label) ? (string) __($label) : $id,
            ];
        }

        return $extensions;
    }

    /**
     * @param  list<string>  $objectTypeRoles
     */
    private function isInScope(mixed $scope, ?string $objectTypeSlug, array $objectTypeRoles): bool
    {
        $objectTypes = is_array($scope) ? array_values(array_filter((array) ($scope['objectTypes'] ?? []), 'is_string')) : [];
        $roles = is_array($scope) ? array_map(Str::lower(...), array_values(array_filter((array) ($scope['roles'] ?? []), 'is_string'))) : [];

        if ($objectTypes === [] && $roles === []) {
            return true;
        }

        return $objectTypeSlug !== null && (in_array($objectTypeSlug, $objectTypes, true)
            || array_intersect($roles, array_map(Str::lower(...), $objectTypeRoles)) !== []);
    }

    /**
     * @param  list<array{extension: array<string, mixed>, order: int}>  $placed
     * @return list<array<string, mixed>>
     */
    private function sorted(array $placed): array
    {
        usort($placed, static fn (array $first, array $second): int => [$first['extension']['order'], $first['order'], $first['extension']['id']]
            <=> [$second['extension']['order'], $second['order'], $second['extension']['id']]);

        return array_column($placed, 'extension');
    }

    /**
     * @param  list<string>  $names
     * @return list<string>
     */
    private function switchedOff(array $names, string $part, ?User $user): array
    {
        $switchedOff = [];

        /** @var array<string, mixed> $switches */
        $switches = $this->config->get('modules.features', []);
        $checked = $this->access === null ? array_intersect($names, array_keys($switches)) : $names;

        foreach ($checked as $name) {
            /** @var array<string, array<string, list<string>>> $features */
            $features = $this->catalog->manifest($name)['features'] ?? [];

            foreach ($features as $feature => $contributions) {
                if (!$this->configuration->enabled($name, $feature) || !($this->access?->allowsModule($name, $feature, $user) ?? true)) {
                    $switchedOff = [...$switchedOff, ...$contributions[$part] ?? []];
                }
            }
        }

        return $switchedOff;
    }

    /**
     * @param  list<string>  $names
     * @return array<string, list<array{value: string, label: string}>>
     */
    private function options(array $names): array
    {
        $options = [];

        foreach ($names as $name) {
            /** @var array<string, list<array{value: string, label: string}>> $contributions */
            $contributions = $this->catalog->manifest($name)['options'] ?? [];

            foreach ($contributions as $point => $entries) {
                $options[$point] = [
                    ...$options[$point] ?? [],
                    ...array_map(static fn (array $entry): array => [...$entry, 'label' => __($entry['label'])], $entries),
                ];
            }
        }

        return $options;
    }

    /**
     * @param  array<array-key, mixed>  $tree
     * @param  list<array<string, mixed>>  $items
     * @return array<array-key, mixed>
     */
    private function appendToNode(array $tree, string $key, array $items, bool &$found): array
    {
        if (($tree['key'] ?? null) === $key) {
            $entries = array_key_exists('items', $tree) ? 'items' : 'children';
            $tree[$entries] = [...($tree[$entries] ?? []), ...$items];
            $found = true;

            return $tree;
        }

        foreach ($tree as $index => $value) {
            if (is_array($value)) {
                $tree[$index] = $this->appendToNode($value, $key, $items, $found);
            }
        }

        return $tree;
    }

    /**
     * @param  array<array-key, mixed>  $nodes
     * @return array<array-key, mixed>
     */
    private function withoutEmptyNodes(array $nodes): array
    {
        $kept = [];

        foreach ($nodes as $node) {
            if (is_array($node) && array_key_exists('children', $node)) {
                $node['children'] = $this->withoutEmptyNodes($node['children']);

                if ($node['children'] === []) {
                    continue;
                }
            }

            $kept[] = $node;
        }

        return $kept;
    }

    /**
     * @param  array<array-key, mixed>  $tree
     * @param  array<string, array<string, mixed>>  $overrides
     * @param  list<string>  $hidden
     * @return array<array-key, mixed>
     */
    private function customizeNavigation(array $tree, array $overrides = [], array $hidden = []): array
    {
        foreach ($tree as $index => $node) {
            if (!is_array($node)) {
                continue;
            }

            $override = isset($node['key']) ? array_replace($overrides[$node['key']] ?? [], $this->config->get('modules.navigation', [])[$node['key']] ?? []) : [];

            if (($override['enabled'] ?? true) === false || in_array($node['key'] ?? null, $hidden, true)) {
                unset($tree[$index]);

                continue;
            }

            $tree[$index] = $this->customizeNavigation(array_replace($node, $override), $overrides, $hidden);
        }

        if (!array_filter(array_keys($tree), 'is_string')) {
            $tree = array_values($tree);
            usort($tree, fn (mixed $first, mixed $second): int => (is_array($first) ? ($first['order'] ?? 100) : 100) <=> (is_array($second) ? ($second['order'] ?? 100) : 100));
        }

        return $tree;
    }

    private function moduleLabel(string $module): string
    {
        if ($module === self::$applicationModule) {
            return (string) __('i18n.backend.config.modules.application_module');
        }

        $label = $this->catalog->manifest($module)['label'] ?? null;

        return is_string($label) ? (string) __($label) : $module;
    }
}
