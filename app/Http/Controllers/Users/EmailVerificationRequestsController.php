<?php

declare(strict_types=1);

namespace App\Http\Controllers\Users;

use App\Actions\Users\RequestEmailVerificationAction;
use App\Http\Controllers\Abstracts\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class EmailVerificationRequestsController extends Controller
{
    public function __construct(private readonly RequestEmailVerificationAction $requestEmailVerification) {}

    public function create(Request $request): InertiaResponse
    {
        return Inertia::render('auth/RequestEmailVerification', [
            'status' => $request->session()->get('status'),
            'linkError' => $request->session()->get('linkError'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->requestEmailVerification->execute($request->only('email'));

        return to_route('verification.request')->with('status', __('i18n.backend.http.controllers.users.email_verification_requests_controller.if_a_registration_awaits_confirmation_a_new_link_was_sent'));
    }
}
