<?php

declare(strict_types=1);

use App\Contracts\Errors\ErrorPageComponentInterface;
use App\Support\Errors\ErrorPageComponents;
use Illuminate\Http\Request;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    $this->bookingPages = new class implements ErrorPageComponentInterface
    {
        public function componentFor(Request $request, int $status): ?string
        {
            return str_starts_with($request->path(), 'booking/') ? 'crm/booking/Error' : null;
        }
    };
});

it('lets the module that owns a public page render its error page', function (): void {
    $components = new ErrorPageComponents([$this->bookingPages]);

    expect($components->componentFor(Request::create('/booking/demo/erstgespraech'), 404))->toBe('crm/booking/Error');
});

it('falls back to the platform error page when no module claims the request', function (): void {
    $components = new ErrorPageComponents([$this->bookingPages]);

    expect($components->componentFor(Request::create('/engine/records'), 404))->toBe('errors/Error')
        ->and((new ErrorPageComponents)->componentFor(Request::create('/booking/demo/x'), 500))->toBe('errors/Error');
});
