<?php

declare(strict_types=1);

namespace App\Enums\Modules;

enum UiExtensionArea: string
{
    case Records = 'records';

    case Timeline = 'timeline';

    case Navigation = 'navigation';

    case Administration = 'administration';

    case Pages = 'pages';

    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Records => __('i18n.backend.enums.modules.ui_extension_area.records'),
            self::Timeline => __('i18n.backend.enums.modules.ui_extension_area.timeline'),
            self::Navigation => __('i18n.backend.enums.modules.ui_extension_area.navigation'),
            self::Administration => __('i18n.backend.enums.modules.ui_extension_area.administration'),
            self::Pages => __('i18n.backend.enums.modules.ui_extension_area.pages'),
            self::Other => __('i18n.backend.enums.modules.ui_extension_area.other'),
        };
    }
}
