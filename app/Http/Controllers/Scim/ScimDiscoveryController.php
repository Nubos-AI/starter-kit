<?php

declare(strict_types=1);

namespace App\Http\Controllers\Scim;

use App\Http\Controllers\Abstracts\Controller;
use App\Support\Scim\ScimResponder;
use App\Support\Scim\ScimServiceProviderDocuments;
use App\Traits\Scim\ResolvesScimTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ScimDiscoveryController extends Controller
{
    use ResolvesScimTenant;

    public function __construct(
        private readonly ScimServiceProviderDocuments $documents,
        private readonly ScimResponder $responder,
    ) {}

    public function serviceProviderConfig(Request $request): JsonResponse
    {
        $this->authorize('provision', $this->scimToken($request));

        return $this->responder->document($this->documents->serviceProviderConfig());
    }

    public function resourceTypes(Request $request): JsonResponse
    {
        $this->authorize('provision', $this->scimToken($request));

        $types = $this->documents->resourceTypes();

        return $this->responder->list($types, count($types), 1);
    }

    public function schemas(Request $request): JsonResponse
    {
        $this->authorize('provision', $this->scimToken($request));

        $schemas = $this->documents->schemas();

        return $this->responder->list($schemas, count($schemas), 1);
    }
}
