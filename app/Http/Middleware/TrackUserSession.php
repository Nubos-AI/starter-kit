<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Users\UserSessionRegistry;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TrackUserSession
{
    private string $trackedKey = 'tracked_session_id';

    public function __construct(private readonly UserSessionRegistry $registry) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (!$request->hasSession()) {
            return $response;
        }

        $user = $request->user();
        $session = $request->session();

        if ($user instanceof User && $session->get($this->trackedKey) !== $session->getId()) {
            $this->registry->remember($user, $session->getId());
            $session->put($this->trackedKey, $session->getId());
        }

        return $response;
    }
}
