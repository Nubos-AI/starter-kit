<?php

declare(strict_types=1);

namespace App\Traits\Scim;

use App\Exceptions\Scim\ScimException;
use App\Models\ScimToken;
use Illuminate\Http\Request;

trait ResolvesScimTenant
{
    private int $scimMaxStartIndex = 1000000;

    /**
     * @throws ScimException
     */
    protected function scimTenantId(Request $request): string
    {
        return $this->scimToken($request)->tenant_id;
    }

    /**
     * @throws ScimException
     */
    protected function scimToken(Request $request): ScimToken
    {
        $token = $request->attributes->get('scim_token');

        if (!$token instanceof ScimToken) {
            throw ScimException::unauthorized();
        }

        return $token;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ScimException
     */
    protected function scimBody(Request $request): array
    {
        if (!$request->isJson()) {
            throw ScimException::invalidSyntax();
        }

        /** @var array<string, mixed> $body */
        $body = $request->json()->all();

        return $body;
    }

    /**
     * @throws ScimException
     */
    protected function scimFilter(Request $request): ?string
    {
        $filter = $request->query('filter');

        if ($filter !== null && !is_string($filter)) {
            throw ScimException::invalidFilter();
        }

        return $filter;
    }

    /**
     * @return array{0: int, 1: int}
     */
    protected function scimPage(Request $request): array
    {
        $startIndex = min(max(1, (int) $request->query('startIndex', '1')), $this->scimMaxStartIndex);
        $count = (int) $request->query('count', (string) config('sso.scim.default_page_size'));
        $limit = min(max(0, $count), (int) config('sso.scim.max_page_size'));

        return [$startIndex, $limit];
    }
}
