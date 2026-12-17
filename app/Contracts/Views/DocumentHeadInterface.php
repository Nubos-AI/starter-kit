<?php

declare(strict_types=1);

namespace App\Contracts\Views;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Http\Request;

interface DocumentHeadInterface
{
    /**
     * @param  array<string, mixed>  $page
     */
    public function headFor(Request $request, array $page): ?Htmlable;
}
