<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Users\PendingTwoFactorChallenge;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class EnsureTwoFactorChallengeIsCurrent
{
    public function __construct(private readonly PendingTwoFactorChallenge $challenge) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!$this->challenge->isOutdated($request->session())) {
            return $next($request);
        }

        Log::info('A pending two-factor challenge was ended because it expired or the account changed meanwhile.', ['user_id' => $request->session()->get('login.id')]);

        $this->challenge->forget($request->session());

        return to_route('login')->with('status', __('i18n.backend.http.middleware.ensure_two_factor_challenge_is_current.your_sign_in_has_expired_please_sign_in_again'));
    }
}
