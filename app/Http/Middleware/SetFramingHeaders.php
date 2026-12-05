<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Tenancy\WelcomeTenantResolver;
use Closure;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpFoundation\Response;

class SetFramingHeaders
{
    private string $frameOptions = 'SAMEORIGIN';

    private string $contentSecurityPolicy = "frame-ancestors 'self'";

    private string $contentTypeOptions = 'nosniff';

    private string $referrerPolicy = 'strict-origin-when-cross-origin';

    private string $strictTransportSecurity = 'max-age=31536000';

    private string $subdomainTransportSecurity = 'includeSubDomains';

    public function __construct(
        private readonly WelcomeTenantResolver $sites,
        private readonly Repository $config,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        $this->setUnlessPresent($response, 'X-Content-Type-Options', $this->contentTypeOptions);
        $this->setUnlessPresent($response, 'Referrer-Policy', $this->referrerPolicy);

        if ($request->isSecure()) {
            $this->setUnlessPresent($response, 'Strict-Transport-Security', $this->strictTransportSecurityFor($request));
        }

        if ($this->isEmbeddable($request)) {
            return $response;
        }

        $this->setUnlessPresent($response, 'X-Frame-Options', $this->frameOptions);
        $this->setUnlessPresent($response, 'Content-Security-Policy', $this->contentSecurityPolicy);

        return $response;
    }

    private function setUnlessPresent(Response $response, string $header, string $value): void
    {
        if (!$response->headers->has($header)) {
            $response->headers->set($header, $value);
        }
    }

    private function strictTransportSecurityFor(Request $request): string
    {
        $host = $request->getHost();

        if ($this->sites->isPlatformHost($host) || $this->sites->isPlatformRoot($host)) {
            return "{$this->strictTransportSecurity}; {$this->subdomainTransportSecurity}";
        }

        return $this->strictTransportSecurity;
    }

    private function isEmbeddable(Request $request): bool
    {
        $route = $request->route();
        $patterns = $this->config->get('security.frame_embeddable_routes');

        if (!$route instanceof Route || !is_array($patterns) || $patterns === []) {
            return false;
        }

        return $route->named(...array_values(array_filter($patterns, is_string(...))));
    }
}
