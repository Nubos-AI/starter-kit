<?php

declare(strict_types=1);

use App\Http\Controllers\Sites\RobotsTxtController;
use App\Http\Controllers\Sso\LoginIdentificationController;
use App\Http\Controllers\Sso\SsoLoginController;
use App\Http\Controllers\Tenancy\WelcomeController;
use App\Http\Controllers\Users\EmailChangeConfirmationController;
use App\Http\Controllers\Users\EmailVerificationRequestsController;
use App\Http\Controllers\Users\EmailVerificationsController;
use App\Http\Controllers\Users\InvitationAcceptanceController;
use App\Http\Middleware\EnsureVerificationLinkIsValid;
use App\Support\Teams\TeamSegment;
use App\Support\Tenancy\WelcomeTenantResolver;
use Illuminate\Support\Facades\Route;

Route::get('/', WelcomeController::class)->name('home');

Route::get('robots.txt', RobotsTxtController::class)
    ->middleware('throttle:120,1')
    ->name('robots');

Route::get('invitations/{token}', [InvitationAcceptanceController::class, 'show'])
    ->middleware('throttle:30,1')
    ->name('invitations.show');
Route::post('invitations/{token}', [InvitationAcceptanceController::class, 'store'])
    ->middleware('throttle:6,1')
    ->name('invitations.accept');

Route::middleware('auth')->group(function () {
    Route::get('email-change/{token}', [EmailChangeConfirmationController::class, 'show'])
        ->middleware('throttle:30,1')
        ->name('email-change.show');
    Route::post('email-change/{token}', [EmailChangeConfirmationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('email-change.confirm');
});

Route::post('email/verify/{id}/{hash}', [EmailVerificationsController::class, 'store'])
    ->middleware([EnsureVerificationLinkIsValid::class, 'throttle:verification'])
    ->name('verification.confirm');
Route::get('email/verification-request', [EmailVerificationRequestsController::class, 'create'])->middleware('guest')->name('verification.request');
Route::post('email/verification-request', [EmailVerificationRequestsController::class, 'store'])->middleware(['guest', 'throttle:verification'])->name('verification.request.send');

Route::post('login/identify', [LoginIdentificationController::class, 'store'])->middleware(['guest', 'throttle:login-identify'])->name('login.identify');
Route::delete('login/identify', [LoginIdentificationController::class, 'destroy'])->middleware('guest')->name('login.identify.forget');
Route::post('auth/sso', [SsoLoginController::class, 'redirect'])->middleware(['guest', 'throttle:sso'])->name('sso.redirect');
Route::get('auth/sso/callback', [SsoLoginController::class, 'callback'])->middleware('throttle:sso')->name('sso.callback');

require __DIR__.'/settings.php';

Route::middleware(['auth', 'verified'])
    ->prefix('{'.TeamSegment::key().'}')
    ->where([TeamSegment::key() => TeamSegment::pattern()])
    ->group(base_path('routes/app.php'));

Route::get('{sitePath}', WelcomeController::class)
    ->where('sitePath', WelcomeTenantResolver::$sitePathPattern)
    ->fallback()
    ->name('home.tenant');
