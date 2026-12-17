<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\FailedPasswordResetResponse;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

it('answers a failed password reset the same way whether or not the address has an account', function (): void {
    $answerTo = static function (string $status, string $accept): array {
        $request = Request::create('/reset-password', 'POST', ['email' => 'ceo@customer.test'], server: ['HTTP_ACCEPT' => $accept]);

        try {
            $response = app(FailedPasswordResetResponse::class, ['status' => $status])->toResponse($request);
        } catch (ValidationException $exception) {
            return $exception->errors();
        }

        $errors = app('session.store')->get('errors');

        return $errors instanceof ViewErrorBag ? $errors->getBag('default')->toArray() : [];
    };

    foreach (['application/json', 'text/html'] as $accept) {
        $unknownAccount = $answerTo(Password::INVALID_USER, $accept);

        expect($unknownAccount)->toHaveKey('email')
            ->and($unknownAccount)->toBe($answerTo(Password::INVALID_TOKEN, $accept));
    }
});
