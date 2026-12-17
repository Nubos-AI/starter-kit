<?php

declare(strict_types=1);

use App\Enums\Modules\ModuleAccessVerdict;
use App\Http\Middleware\EnsureModuleAvailable;
use App\Support\Modules\DeferredRouteModuleCheck;
use App\Support\Modules\ModuleAccess;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    $this->middlewareFor = function (ModuleAccessVerdict $verdict): EnsureModuleAvailable {
        $access = Mockery::mock(ModuleAccess::class);
        $access->shouldReceive('routeVerdict')->andReturn($verdict);

        $router = Mockery::mock(Router::class);
        $router->shouldReceive('gatherRouteMiddleware')->andReturn([Authenticate::class]);

        return new EnsureModuleAvailable($access, Mockery::mock(DeferredRouteModuleCheck::class), $router);
    };

    $this->request = function (): Request {
        $request = Request::create('/acme/courses/catalog');
        $route = new Route('GET', 'acme/courses/catalog', static fn (): null => null);
        $route->name('courses.catalog.index');
        $route->bind($request);
        $request->setRouteResolver(static fn (): Route => $route);

        return $request;
    };
});

afterEach(function (): void {
    Mockery::close();
});

it('answers a route of an app deactivated for the tenant with 404, one the user may not use with 403, and reaches the controller only when allowed', function (): void {
    $reached = 0;
    $next = function () use (&$reached): Response {
        $reached++;

        return new Response('page');
    };

    expect(fn () => ($this->middlewareFor)(ModuleAccessVerdict::Unavailable)->handle(($this->request)(), $next))->toThrow(NotFoundHttpException::class)
        ->and(fn () => ($this->middlewareFor)(ModuleAccessVerdict::Forbidden)->handle(($this->request)(), $next))->toThrow(AccessDeniedHttpException::class)
        ->and($reached)->toBe(0);

    $response = ($this->middlewareFor)(ModuleAccessVerdict::Allowed)->handle(($this->request)(), $next);

    expect($response->getContent())->toBe('page')
        ->and($reached)->toBe(1);
});
