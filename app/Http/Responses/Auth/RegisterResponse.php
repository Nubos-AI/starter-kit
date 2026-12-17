<?php

declare(strict_types=1);

namespace App\Http\Responses\Auth;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\RegisterResponse as RegisterResponseContract;
use Symfony\Component\HttpFoundation\Response;

class RegisterResponse implements RegisterResponseContract
{
    /**
     * @param  Request  $request
     */
    public function toResponse($request): Response
    {
        $message = __('i18n.backend.http.responses.auth.register_response.check_your_inbox');

        if ($request->wantsJson()) {
            return new JsonResponse(['message' => $message], 202);
        }

        return redirect()->route('login')->with('status', $message);
    }
}
