<?php

declare(strict_types=1);

namespace App\Support\Errors;

use App\Contracts\Errors\ErrorPageComponentInterface;
use Illuminate\Http\Request;

class ErrorPageComponents
{
    public string $default = 'errors/Error';

    /**
     * @param  iterable<ErrorPageComponentInterface>  $components
     */
    public function __construct(private readonly iterable $components = []) {}

    public function componentFor(Request $request, int $status): string
    {
        foreach ($this->components as $component) {
            $claimed = $component->componentFor($request, $status);

            if ($claimed !== null) {
                return $claimed;
            }
        }

        return $this->default;
    }
}
