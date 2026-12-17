<?php

declare(strict_types=1);

use App\Actions\Users\UpdateUserAction;
use App\Http\Middleware\SetLocale;
use App\Models\User;
use App\Support\ExtraColumns\ExtraColumnInput;
use App\Support\Localization\SupportedLocales;
use App\Support\Users\RegisteredEmailDirectory;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\App;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\ModelStub;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    $config = Mockery::mock(Repository::class);
    $config->shouldReceive('get')->with('app.supported_locales', Mockery::any())->andReturn(['de', 'en']);
    $config->shouldReceive('get')->with('app.default_locale', Mockery::any())->andReturn('de');

    $this->locales = new SupportedLocales($config);

    $this->resolveLocale = function (?string $storedLocale, string $browserLanguage): string {
        $request = Request::create('/dashboard', 'GET', server: ['HTTP_ACCEPT_LANGUAGE' => $browserLanguage]);
        $request->setLaravelSession(new Store('test', new ArraySessionHandler(1)));
        $request->setUserResolver(fn (): User => ModelStub::make(User::class, ['id' => ModelStub::ulid('person'), 'locale' => $storedLocale]));

        (new SetLocale($this->locales))->handle($request, static fn (): Response => new Response);

        return App::getLocale();
    };
});

it('serves the interface in the language stored for the user and ignores a stored value outside the supported locales', function (): void {
    expect(($this->resolveLocale)('en', 'de-DE,de;q=0.9'))->toBe('en')
        ->and(($this->resolveLocale)('../../../etc/passwd', 'de-DE,de;q=0.9'))->toBe('de')
        ->and(($this->resolveLocale)(null, 'en-US,en;q=0.9'))->toBe('en');
});

it('refuses to store a language outside the supported locales and writes nothing', function (): void {
    $extraColumns = Mockery::mock(ExtraColumnInput::class);
    $extraColumns->shouldReceive('rules')->andReturn([]);
    $extraColumns->shouldReceive('attributes')->andReturn([]);
    $extraColumns->shouldNotReceive('values');

    $user = ModelStub::make(User::class, ['id' => ModelStub::ulid('person'), 'status' => 'accepted', 'first_name' => 'Pat', 'last_name' => 'Doe']);

    $action = new UpdateUserAction($extraColumns, $this->locales, Mockery::mock(RegisteredEmailDirectory::class));

    expect(fn () => $action->execute($user, ['first_name' => 'Pat', 'last_name' => 'Doe', 'locale' => '../de']))
        ->toThrow(ValidationException::class);
});
