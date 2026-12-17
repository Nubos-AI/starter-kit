<?php

declare(strict_types=1);

namespace App\Support\Views;

use App\Contracts\Views\DocumentHeadInterface;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Http\Request;

class DocumentHeads
{
    /**
     * @param  iterable<DocumentHeadInterface>  $heads
     */
    public function __construct(private readonly iterable $heads = []) {}

    /**
     * @param  array<string, mixed>  $page
     */
    public function headFor(Request $request, array $page): ?Htmlable
    {
        foreach ($this->heads as $head) {
            $html = $head->headFor($request, $page);

            if ($html !== null) {
                return $html;
            }
        }

        return null;
    }
}
