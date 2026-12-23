<?php

declare(strict_types=1);

namespace App\Providers;

use App\Actions\Users\AuthenticatePasswordLoginAction;
use App\Actions\Users\CreateUserAction;
use App\Actions\Users\ResetUserPasswordAction;
use App\DTOs\Sso\LoginIdentityData;
use App\Enums\Sso\SsoFailure;
use App\Enums\Users\Salutation;
use App\Http\Controllers\Users\EmailVerificationsController;
use App\Http\Controllers\Users\UserRegistrationController;
use App\Http\Middleware\EnsureTwoFactorChallengeIsCurrent;
use App\Http\Middleware\EnsureVerificationLinkIsValid;
use App\Http\Responses\Auth\FailedPasswordResetLinkRequestResponse;
use App\Http\Responses\Auth\FailedPasswordResetResponse;
use App\Http\Responses\Auth\LoginResponse;
use App\Http\Responses\Auth\LogoutResponse;
use App\Http\Responses\Auth\RegisterResponse;
use App\Models\User;
use App\Support\Sso\SsoEnforcementGate;
use App\Support\Users\LoginAccountLimiter;
use App\Support\Users\RedirectIfTwoFactorChallenged;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse as FailedPasswordResetLinkRequestResponseContract;
use Laravel\Fortify\Contracts\FailedPasswordResetResponse as FailedPasswordResetResponseContract;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;
use Laravel\Fortify\Contracts\RedirectsIfTwoFactorAuthenticatable;
use Laravel\Fortify\Contracts\RegisterResponse as RegisterResponseContract;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Controllers\RegisteredUserController;
use Laravel\Passkeys\Passkeys;

class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(LoginResponseContract::class, LoginResponse::class);
        $this->app->singleton(LogoutResponseContract::class, LogoutResponse::class);
        $this->app->bind(FailedPasswordResetLinkRequestResponseContract::class, FailedPasswordResetLinkRequestResponse::class);
        $this->app->bind(FailedPasswordResetResponseContract::class, FailedPasswordResetResponse::class);
        $this->app->singleton(RegisterResponseContract::class, RegisterResponse::class);
        $this->app->bind(RegisteredUserController::class, UserRegistrationController::class);
        $this->app->scoped(RedirectsIfTwoFactorAuthenticatable::class, RedirectIfTwoFactorChallenged::class);
    }

    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
        $this->configurePasswordReset();
        $this->configureEmailVerification();
        $this->configureTwoFactorChallenge();
    }

    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPasswordAction::class);
        Fortify::createUsersUsing(CreateUserAction::class);
        Fortify::authenticateUsing($this->authenticator());
        Passkeys::authorizeLoginUsing(function (Request $request, mixed $user): bool {
            if (!$user instanceof User || $user->is_service || !$user->status->canAuthenticate()) {
                return false;
            }

            $this->refuseEnforcedLocalLogin($user, 'credential');

            return true;
        });
    }

    /**
     * @return callable(Request): ?User
     */
    private function authenticator(): callable
    {
        return fn (Request $request): ?User => $this->app->make(AuthenticatePasswordLoginAction::class)->execute(
            Fortify::username(),
            (string) $request->input(Fortify::username()),
            (string) $request->input('password'),
            (string) $request->ip(),
        );
    }

    private function loginAccountOf(Request $request): string
    {
        return LoginAccountLimiter::accountOf($this->textOf($request, Fortify::username()));
    }

    private function mailboxOf(string $email): string
    {
        return Str::transliterate(Str::lower(trim($email)));
    }

    private function textOf(Request $request, string $key): string
    {
        $value = $request->input($key);

        return is_string($value) ? $value : '';
    }

    /**
     * @throws ValidationException
     */
    private function refuseEnforcedLocalLogin(User $user, string $field): void
    {
        if ($this->app->make(SsoEnforcementGate::class)->blocksLocalLogin($user)) {
            throw ValidationException::withMessages([$field => SsoFailure::LocalLoginEnforced->label()]);
        }
    }

    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/Login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
            'ssoError' => $request->session()->get('ssoError'),
            'identity' => LoginIdentityData::fromSession($request->session()->get(LoginIdentityData::$sessionKey))?->toPayload(),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/ResetPassword', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/ForgotPassword', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/VerifyEmail', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::registerView(fn () => Inertia::render('auth/Register', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
            'salutations' => Salutation::options(),
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/TwoFactorChallenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/ConfirmPassword'));
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            $account = (string) $request->session()->get('login.id');

            return [
                Limit::perMinute(5)->by($account),
                Limit::perHour((int) config('fortify.two_factor_attempts_per_account_per_hour'))->by("two-factor-account:{$account}"),
            ];
        });

        RateLimiter::for('login', fn (Request $request): Limit => Limit::perMinute(5)->by("{$this->loginAccountOf($request)}|{$request->ip()}"));

        RateLimiter::for('login-identify', fn (Request $request): array => [
            Limit::perMinute((int) config('fortify.login_identifications_per_account_per_minute'))->by("{$this->loginAccountOf($request)}|{$request->ip()}"),
            Limit::perMinute((int) config('fortify.login_identifications_per_address_per_minute'))->by("address:{$request->ip()}"),
        ]);

        RateLimiter::for('sso', function (Request $request) {
            return Limit::perMinute((int) config('sso.oidc.start_attempts_per_minute'))->by("{$request->route()?->getName()}|{$request->ip()}");
        });

        RateLimiter::for('registration', function (Request $request) {
            return [
                Limit::perMinute(5)->by((string) $request->ip()),
                Limit::perHour((int) config('fortify.registration_attempts_per_email_per_hour'))->by("registration-email:{$this->mailboxOf($this->textOf($request, 'email'))}"),
            ];
        });

        RateLimiter::for('verification', function (Request $request): array {
            $user = $request->user();
            $visitor = $user instanceof User ? (string) $user->getKey() : (string) $request->ip();
            $limits = [Limit::perMinute(6)->by($visitor)];

            if (!$request->routeIs('verification.send', 'verification.request.send')) {
                return $limits;
            }

            $email = $this->mailboxOf($user instanceof User ? $user->email : $this->textOf($request, 'email'));

            return [
                ...$limits,
                Limit::perHour((int) config('fortify.verification_mails_per_email_per_hour'))->by("verification-email:{$email}"),
            ];
        });

        RateLimiter::for('passkeys', function (Request $request) {
            return [
                Limit::perMinute(10)->by(
                    ($request->input('credential.id') ?: $request->session()->getId()).'|'.$request->ip(),
                ),
                Limit::perMinute(10)->by('ip:'.$request->ip()),
            ];
        });
    }

    private function configurePasswordReset(): void
    {
        ResetPassword::createUrlUsing(fn (User $notifiable, string $token): string => rtrim((string) config('app.url'), '/').route('password.reset', [
            'token' => $token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], absolute: false));

        $this->app->booted(fn () => $this->app->booted(function (): void {
            foreach (['password.email', 'password.update', 'password.confirm.store'] as $name) {
                Route::getRoutes()->getByName($name)?->middleware('throttle:6,1');
            }

            Route::getRoutes()->getByName('register.store')?->middleware('throttle:registration');
        }));
    }

    private function configureEmailVerification(): void
    {
        VerifyEmail::createUrlUsing(fn (User $notifiable): string => rtrim((string) config('app.url'), '/').URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes((int) config('auth.verification.expire', 60)),
            [
                'id' => $notifiable->getKey(),
                'hash' => sha1($notifiable->getEmailForVerification()),
            ],
            absolute: false,
        ));

        $this->app->booted(fn () => $this->app->booted(function (): void {
            $route = Route::getRoutes()->getByName('verification.verify');

            if ($route === null) {
                return;
            }

            $signedInOnly = config('fortify.auth_middleware', 'auth').':'.config('fortify.guard');

            $route->uses([EmailVerificationsController::class, 'show'])->setAction([
                ...$route->getAction(),
                'middleware' => array_map(
                    static fn (mixed $middleware): mixed => $middleware === 'signed' ? EnsureVerificationLinkIsValid::class : $middleware,
                    array_values(array_diff((array) $route->getAction('middleware'), [$signedInOnly])),
                ),
            ]);
        }));
    }

    private function configureTwoFactorChallenge(): void
    {
        $this->app->booted(fn () => $this->app->booted(function (): void {
            foreach (['two-factor.login', 'two-factor.login.store'] as $name) {
                Route::getRoutes()->getByName($name)?->middleware(EnsureTwoFactorChallengeIsCurrent::class);
            }
        }));
    }
}
