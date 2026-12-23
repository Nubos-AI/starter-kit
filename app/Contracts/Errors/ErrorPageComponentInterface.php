<?php

declare(strict_types=1);

namespace App\Contracts\Errors;

use Illuminate\Http\Request;

interface ErrorPageComponentInterface
{
    public function componentFor(Request $request, int $status): ?string;
}
