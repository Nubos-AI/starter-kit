<?php

declare(strict_types=1);

namespace App\Support\Modules;

use App\Enums\Modules\UiExtensionArea;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Support\Str;

class UiExtensionPoints
{
    public static string $coreOrigin = 'core';

    /** @var list<array{origin: string, name: string, label: ?string, hint: ?string, area: string}>|null */
    private ?array $declarations = null;

    /** @var list<array{value: string, label: string}>|null */
    private ?array $areas = null;

    public function __construct(
        private readonly ModuleCatalog $catalog,
        private readonly Repository $config,
        private readonly Translator $translator,
    ) {}

    /**
     * @return list<array{origin: string, name: string, label: ?string, hint: ?string, area: string}>
     */
    public function declarations(): array
    {
        if ($this->declarations !== null) {
            return $this->declarations;
        }

        /** @var list<array<string, mixed>> $corePoints */
        $corePoints = $this->config->get('modules.core_points', []);
        $declarations = array_map(fn (array $point): array => $this->declaration(self::$coreOrigin, $point), $corePoints);

        foreach ($this->catalog->all() as $module) {
            /** @var list<array<string, mixed>> $points */
            $points = $this->catalog->manifest($module)['points'] ?? [];

            foreach ($points as $point) {
                $declarations[] = $this->declaration($module, $point);
            }
        }

        return $this->declarations = array_values(array_filter(
            $declarations,
            static fn (array $declaration): bool => $declaration['name'] !== '',
        ));
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function areas(): array
    {
        if ($this->areas !== null) {
            return $this->areas;
        }

        $areas = [];

        foreach (UiExtensionArea::cases() as $area) {
            if ($area !== UiExtensionArea::Other) {
                $areas[$area->value] = $area->label();
            }
        }

        foreach ($this->catalog->all() as $module) {
            /** @var list<array<string, mixed>> $declared */
            $declared = $this->catalog->manifest($module)['areas'] ?? [];

            foreach ($declared as $area) {
                if (is_string($area['value'] ?? null) && is_string($area['label'] ?? null) && !isset($areas[$area['value']])) {
                    $areas[$area['value']] = $this->translated($area['label']) ?? $area['value'];
                }
            }
        }

        $areas[UiExtensionArea::Other->value] = UiExtensionArea::Other->label();

        return $this->areas = array_map(
            static fn (string $value, string $label): array => ['value' => $value, 'label' => $label],
            array_keys($areas),
            array_values($areas),
        );
    }

    /**
     * @return array{origin: string, name: string, label: ?string, hint: ?string, area: string}|null
     */
    public function find(string $point): ?array
    {
        $declarations = $this->declarations();

        foreach ($declarations as $declaration) {
            if ($declaration['name'] === $point) {
                return $declaration;
            }
        }

        foreach ($declarations as $declaration) {
            if (str_contains($declaration['name'], '*') && Str::is($declaration['name'], $point)) {
                return $declaration;
            }
        }

        return null;
    }

    /**
     * @return array{label: string, hint: ?string, area: string}
     */
    public function describe(string $point): array
    {
        $declaration = $this->find($point);

        return [
            'label' => $this->translated($declaration['label'] ?? null) ?? $point,
            'hint' => $this->translated($declaration['hint'] ?? null),
            'area' => $declaration['area'] ?? UiExtensionArea::Other->value,
        ];
    }

    public function isTranslated(string $key): bool
    {
        return $this->translator->get($key) !== $key;
    }

    /**
     * @param  array<string, mixed>  $point
     * @return array{origin: string, name: string, label: ?string, hint: ?string, area: string}
     */
    private function declaration(string $origin, array $point): array
    {
        $area = $point['area'] ?? null;

        return [
            'origin' => $origin,
            'name' => is_string($point['name'] ?? null) ? $point['name'] : '',
            'label' => is_string($point['label'] ?? null) && $point['label'] !== '' ? $point['label'] : null,
            'hint' => is_string($point['hint'] ?? null) && $point['hint'] !== '' ? $point['hint'] : null,
            'area' => is_string($area) && $this->isKnownArea($area) ? $area : UiExtensionArea::Other->value,
        ];
    }

    private function isKnownArea(string $area): bool
    {
        return in_array($area, array_column($this->areas(), 'value'), true);
    }

    private function translated(?string $key): ?string
    {
        if ($key === null) {
            return null;
        }

        $translated = $this->translator->get($key);

        return is_string($translated) ? $translated : null;
    }
}
