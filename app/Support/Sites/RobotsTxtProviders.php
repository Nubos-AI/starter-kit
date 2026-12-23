<?php

declare(strict_types=1);

namespace App\Support\Sites;

use App\Contracts\Sites\RobotsTxtProviderInterface;
use Illuminate\Http\Request;

class RobotsTxtProviders
{
    public string $defaultContent = "User-agent: *\nDisallow:\n";

    /**
     * @param  iterable<RobotsTxtProviderInterface>  $providers
     */
    public function __construct(private readonly iterable $providers = []) {}

    public function contentFor(Request $request): string
    {
        foreach ($this->providers as $provider) {
            $content = $provider->robotsTxtFor($request);

            if ($content !== null) {
                return $content;
            }
        }

        return $this->defaultContent;
    }
}
