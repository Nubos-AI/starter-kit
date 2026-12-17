<?php

declare(strict_types=1);

namespace App\Contracts\Sites;

use Illuminate\Http\Request;

interface RobotsTxtProviderInterface
{
    public function robotsTxtFor(Request $request): ?string;
}
