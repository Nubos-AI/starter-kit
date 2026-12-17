<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\UrlGenerator;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class EnsureVerificationLinkIsValid
{
    public function __construct(private readonly UrlGenerator $urls) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->urls->hasValidRelativeSignature($request)) {
            return $next($request);
        }

        Log::info('A verification link was refused because it is expired or was altered.', ['user_id' => $request->route('id')]);

        return to_route('verification.request')->with('linkError', __('i18n.backend.http.middleware.ensure_verification_link_is_valid.the_link_is_invalid_or_expired_request_a_new_one'));
    }
}
