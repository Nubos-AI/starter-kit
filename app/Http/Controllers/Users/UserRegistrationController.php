<?php

declare(strict_types=1);

namespace App\Http\Controllers\Users;

use App\Actions\Users\NotifyExistingAccountRegistrationAction;
use App\Exceptions\Users\ExistingAccountRegistrationException;
use App\Http\Controllers\Abstracts\Controller;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\CreatesNewUsers;
use Laravel\Fortify\Contracts\RegisterResponse;
use Laravel\Fortify\Contracts\RegisterViewResponse;

class UserRegistrationController extends Controller
{
    public function __construct(
        private readonly CreatesNewUsers $creator,
        private readonly NotifyExistingAccountRegistrationAction $notifyExistingAccount,
        private readonly RegisterViewResponse $registerView,
        private readonly RegisterResponse $registered,
    ) {}

    public function create(): RegisterViewResponse
    {
        return $this->registerView;
    }

    public function store(Request $request): RegisterResponse
    {
        try {
            $user = $this->creator->create($request->all());
        } catch (ExistingAccountRegistrationException $exception) {
            $this->notifyExistingAccount->execute($exception->account);

            return $this->registered;
        }

        if (!$user->hasVerifiedEmail()) {
            $user->sendEmailVerificationNotification();
        }

        return $this->registered;
    }
}
