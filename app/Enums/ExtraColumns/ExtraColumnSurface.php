<?php

declare(strict_types=1);

namespace App\Enums\ExtraColumns;

enum ExtraColumnSurface: string
{
    case Form = 'form';

    case Detail = 'detail';

    case List = 'list';

    case Api = 'api';

    case Pdf = 'pdf';

    case Portal = 'portal';

    case Export = 'export';
}
