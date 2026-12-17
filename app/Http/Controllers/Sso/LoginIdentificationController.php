<?php

declare(strict_types=1);

namespace App\Http\Controllers\Sso;

use App\Actions\Sso\IdentifyLoginAction;
use App\DTOs\Sso\LoginIdentityData;
use App\Http\Controllers\Abstracts\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class LoginIdentificationController extends Controller
{
    public function __construct(
        private readonly IdentifyLoginAction $identifyLogin,
    ) {}

    /**
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $identity = $this->identifyLogin->execute($request->only('email'));

        $request->session()->put(LoginIdentityData::$sessionKey, $identity->toSession());

        return to_route('login');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->session()->forget(LoginIdentityData::$sessionKey);

        return to_route('login');
    }
}
