<?php

declare(strict_types=1);

use App\Actions\Users\InviteUsersAction;
use App\Actions\Users\UpdateUserAction;
use App\DTOs\Users\InvitationResultData;
use App\Enums\Users\UserStatus;
use App\Http\Controllers\Users\UserInvitationsController;
use App\Models\User;
use App\Support\ExtraColumns\ExtraColumnInput;
use App\Support\Localization\SupportedLocales;
use App\Support\Users\RegisteredEmailDirectory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\ResponseFactory;
use Tests\Support\Doubles\GateSpy;
use Tests\Support\Doubles\StaticPresenceVerifier;
use Tests\Support\Doubles\StaticQueryConnection;
use Tests\Support\ModelStub;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

afterEach(function (): void {
    StaticQueryConnection::uninstall();
    Mockery::close();
});

it('answers an invitation identically whether the address was invited, invited again or belongs to somebody else', function (): void {
    GateSpy::allowing('invite');
    URL::defaults(['activeTeam' => ModelStub::ulid('team')]);
    $actor = ModelStub::make(User::class, ['id' => ModelStub::ulid('owner'), 'tenant_id' => ModelStub::ulid('tenant')]);

    $toastFor = function (InvitationResultData $result) use ($actor): mixed {
        $inviteUsers = Mockery::mock(InviteUsersAction::class);
        $inviteUsers->shouldReceive('execute')->once()->andReturn($result);
        app()->instance(InviteUsersAction::class, $inviteUsers);

        $request = Request::create('/users/invite', 'POST', ['emails' => 'person@example.test']);
        $request->setUserResolver(static fn (): User => $actor);

        $toast = null;
        Inertia::shouldReceive('flash')->once()->andReturnUsing(static function (string $key, mixed $value) use (&$toast): ResponseFactory {
            $toast = $value;

            return new ResponseFactory;
        });

        app(UserInvitationsController::class)->store($request);

        return $toast;
    };

    $invited = $toastFor(new InvitationResultData(['person@example.test'], [], []));

    expect($invited)->toBeArray()
        ->and($toastFor(new InvitationResultData([], ['person@example.test'], [])))->toBe($invited)
        ->and($toastFor(new InvitationResultData([], [], ['person@example.test'])))->toBe($invited);
});

it('keeps the address of an invited person without any hint when the new one belongs to another tenant', function (): void {
    StaticPresenceVerifier::install(['users' => ['held@example.test']])->ownedByTenant(ModelStub::ulid('other-tenant'));
    StaticQueryConnection::install(static fn (): array => [], static fn (): int => 1);

    $extraColumns = Mockery::mock(ExtraColumnInput::class);
    $extraColumns->shouldReceive('rules', 'attributes', 'values')->andReturn([]);
    $locales = Mockery::mock(SupportedLocales::class);
    $locales->shouldReceive('all')->andReturn(['de']);

    $directory = Mockery::mock(RegisteredEmailDirectory::class);
    $directory->shouldReceive('accountFor')->with('held@example.test')->andReturn(ModelStub::make(User::class, ['id' => ModelStub::ulid('holder'), 'tenant_id' => ModelStub::ulid('other-tenant')]));
    $directory->shouldReceive('accountFor')->with('free@example.test')->andReturnNull();

    $action = new UpdateUserAction($extraColumns, $locales, $directory);
    $invitee = static fn (): User => ModelStub::make(User::class, ['id' => ModelStub::ulid('invitee'), 'tenant_id' => ModelStub::ulid('tenant'), 'status' => UserStatus::Invited->value, 'email' => 'typo@example.test']);
    $errorsFor = static function (string $email) use ($action, $invitee): array {
        try {
            $action->execute($invitee(), ['first_name' => '', 'last_name' => 'Doe', 'email' => $email]);
        } catch (ValidationException $exception) {
            return $exception->errors();
        }

        return [];
    };

    $kept = $action->execute($invitee(), ['first_name' => 'Pat', 'last_name' => 'Doe', 'email' => 'Held@example.test']);
    $moved = $action->execute($invitee(), ['first_name' => 'Pat', 'last_name' => 'Doe', 'email' => 'free@example.test']);

    expect($kept->email)->toBe('typo@example.test')
        ->and($kept->first_name)->toBe('Pat')
        ->and($moved->email)->toBe('free@example.test')
        ->and(array_keys($errorsFor('held@example.test')))->toBe(['first_name'])
        ->and($errorsFor('held@example.test'))->toBe($errorsFor('free@example.test'));
});
