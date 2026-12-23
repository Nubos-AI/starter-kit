<?php

declare(strict_types=1);

use App\Actions\Tenancy\ProvisionTenantAction;
use App\Actions\Users\CreateUserAction;
use App\Actions\Users\NotifyExistingAccountRegistrationAction;
use App\DTOs\Tenancy\TenantRegistrationData;
use App\Http\Controllers\Users\UserRegistrationController;
use App\Http\Responses\Auth\RegisterResponse;
use App\Models\User;
use App\Support\Users\RegisteredEmailDirectory;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Laravel\Fortify\Contracts\RegisterViewResponse;
use Tests\Support\ModelStub;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    $this->existingAccount = ModelStub::make(User::class, [
        'id' => ModelStub::ulid('existing-account'),
        'tenant_id' => ModelStub::ulid('existing-tenant'),
        'email' => 'owner@example.test',
    ]);
    $this->freshAccount = ModelStub::make(User::class, [
        'id' => ModelStub::ulid('fresh-account'),
        'tenant_id' => ModelStub::ulid('fresh-tenant'),
        'email' => 'newcomer@example.test',
    ]);

    $this->registeredEmails = Mockery::mock(RegisteredEmailDirectory::class);
    $this->registeredEmails->shouldReceive('accountFor')->with('owner@example.test')->andReturn($this->existingAccount);
    $this->registeredEmails->shouldReceive('accountFor')->with('newcomer@example.test')->andReturnNull();

    $this->provisionTenant = Mockery::mock(ProvisionTenantAction::class);
    $this->notifyExistingAccount = Mockery::mock(NotifyExistingAccountRegistrationAction::class);

    $this->controller = new UserRegistrationController(
        new CreateUserAction($this->provisionTenant, $this->registeredEmails),
        $this->notifyExistingAccount,
        Mockery::mock(RegisterViewResponse::class),
        new RegisterResponse,
    );

    $this->submit = function (string $email): array {
        $request = Request::create('/register', 'POST', [
            'company_name' => 'Probe GmbH',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'email' => $email,
            'password' => 'Correct-Horse-Battery-91!',
            'password_confirmation' => 'Correct-Horse-Battery-91!',
        ]);

        $response = $this->controller->store($request)->toResponse($request);

        expect($response)->toBeInstanceOf(RedirectResponse::class);

        return [
            'status' => $response->getStatusCode(),
            'target' => $response->getTargetUrl(),
            'flash' => $response->getSession()?->get('status'),
        ];
    };
});

afterEach(function (): void {
    Mockery::close();
});

it('answers a sign-up for an already registered email exactly like a fresh sign-up, provisions no tenant and mails the owner instead', function (): void {
    $this->provisionTenant->shouldReceive('execute')
        ->once()
        ->with(Mockery::on(fn (TenantRegistrationData $data): bool => $data->email === 'newcomer@example.test'))
        ->andReturn($this->freshAccount);
    Notification::fake();
    $this->notifyExistingAccount->shouldReceive('execute')->once()->with($this->existingAccount);
    Hash::shouldReceive('make')->once()->with('Correct-Horse-Battery-91!')->andReturn('decoy-hash');

    $fresh = ($this->submit)('newcomer@example.test');
    $duplicate = ($this->submit)('  Owner@Example.TEST ');

    expect($duplicate)->toBe($fresh)
        ->and($duplicate['status'])->toBe(302)
        ->and($duplicate['target'])->toBe(route('login'))
        ->and($duplicate['flash'])->toBe(__('i18n.backend.http.responses.auth.register_response.check_your_inbox'));

    Notification::assertSentTo($this->freshAccount, VerifyEmail::class);
    Notification::assertNotSentTo($this->existingAccount, VerifyEmail::class);
});
