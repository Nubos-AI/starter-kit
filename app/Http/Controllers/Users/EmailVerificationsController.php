<?php

declare(strict_types=1);

namespace App\Http\Controllers\Users;

use App\Actions\Users\VerifyEmailAddressAction;
use App\Http\Controllers\Abstracts\Controller;
use App\Support\Users\RegisteredEmailDirectory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class EmailVerificationsController extends Controller
{
    public function __construct(
        private readonly RegisteredEmailDirectory $accounts,
        private readonly VerifyEmailAddressAction $verifyEmailAddress,
    ) {}

    public function show(Request $request, string $id, string $hash): InertiaResponse|RedirectResponse
    {
        $this->authorize('verifyEmailAddress', [$account = $this->accounts->signInAccountByKeyOrFail($id), $hash]);

        if ($account->hasVerifiedEmail()) {
            return $this->verified($request);
        }

        return Inertia::render('auth/ConfirmEmail', [
            'id' => $id,
            'hash' => $hash,
            'expires' => $request->string('expires')->toString(),
            'signature' => $request->string('signature')->toString(),
            'email' => $account->email,
        ]);
    }

    public function store(Request $request, string $id, string $hash): RedirectResponse
    {
        $this->authorize('verifyEmailAddress', [$account = $this->accounts->signInAccountByKeyOrFail($id), $hash]);

        $this->verifyEmailAddress->execute($account, $request->only(['password']));

        return $this->verified($request);
    }

    private function verified(Request $request): RedirectResponse
    {
        if ($request->user() !== null) {
            return redirect()->intended(route('home'));
        }

        return to_route('login')->with('status', __('i18n.backend.http.controllers.users.email_verifications_controller.email_address_confirmed_please_sign_in'));
    }
}
