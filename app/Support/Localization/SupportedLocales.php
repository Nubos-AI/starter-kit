<?php

declare(strict_types=1);

namespace App\Support\Localization;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Str;

class SupportedLocales
{
    public function __construct(private readonly Repository $config) {}

    /**
     * @return list<string>
     */
    public function all(): array
    {
        $configured = $this->config->get('app.supported_locales', []);

        return array_values(array_filter(
            is_array($configured) ? $configured : [],
            static fn (mixed $locale): bool => is_string($locale) && preg_match('/^[a-z]{2}(_[A-Z]{2})?$/', $locale) === 1,
        ));
    }

    public function default(): string
    {
        $default = $this->config->get('app.default_locale', 'de');

        return is_string($default) && $this->isSupported($default) ? $default : ($this->all()[0] ?? 'de');
    }

    public function isSupported(mixed $locale): bool
    {
        return is_string($locale) && in_array($locale, $this->all(), true);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function options(): array
    {
        return array_map(
            static function (string $locale): array {
                $key = "i18n.backend.support.localization.supported_locales.{$locale}";
                $label = __($key);

                return [
                    'value' => $locale,
                    'label' => is_string($label) && $label !== $key ? $label : Str::upper($locale),
                ];
            },
            $this->all(),
        );
    }
}
