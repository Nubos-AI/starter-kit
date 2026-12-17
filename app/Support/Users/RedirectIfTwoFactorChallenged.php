<?php

declare(strict_types=1);

namespace App\Support\Users;

use App\Models\User;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\Request;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\LoginRateLimiter;
use Symfony\Component\HttpFoundation\Response;

class RedirectIfTwoFactorChallenged extends RedirectIfTwoFactorAuthenticatable
{
    public function __construct(
        StatefulGuard $guard,
        LoginRateLimiter $limiter,
        private readonly PendingTwoFactorChallenge $challenge,
    ) {
        parent::__construct($guard, $limiter);
    }

    /**
     * @param  Request  $request
     * @param  User  $user
     */
    protected function twoFactorChallengeResponse($request, $user): Response
    {
        $this->challenge->bind($request->session(), $user);

        return parent::twoFactorChallengeResponse($request, $user);
    }
}
