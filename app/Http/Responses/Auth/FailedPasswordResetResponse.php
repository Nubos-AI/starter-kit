<?php

declare(strict_types=1);

namespace App\Http\Responses\Auth;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\FailedPasswordResetResponse as FailedPasswordResetResponseContract;
use Symfony\Component\HttpFoundation\Response;

class FailedPasswordResetResponse implements FailedPasswordResetResponseContract
{
    /**
     * @param  Request  $request
     *
     * @throws ValidationException
     */
    public function toResponse($request): Response
    {
        $errors = ['email' => (string) trans(Password::INVALID_TOKEN)];

        if ($request->wantsJson()) {
            throw ValidationException::withMessages($errors);
        }

        return back()
            ->withInput($request->only('email'))
            ->withErrors($errors);
    }
}
