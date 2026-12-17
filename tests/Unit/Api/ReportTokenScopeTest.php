<?php

declare(strict_types=1);

use App\DTOs\Reports\ReportLinkedFieldBinding;
use App\Http\Middleware\Api\EnsureReportAbility;
use App\Models\FieldDefinition;
use App\Models\ObjectType;
use App\Models\User;
use App\Support\Engine\ObjectTypeRegistry;
use App\Support\Reports\ReportLinkedFieldResolver;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Laravel\Sanctum\Exceptions\MissingAbilityException;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\AccessContext;
use Tests\Support\Doubles\StaticQueryConnection;
use Tests\Support\ModelStub;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    $tenant = AccessContext::tenant();
    $dealsId = ModelStub::ulid('deals');
    $contacts = ModelStub::make(ObjectType::class, ['id' => ModelStub::ulid('contacts'), 'tenant_id' => $tenant->getKey(), 'slug' => 'contacts']);
    $email = ModelStub::make(FieldDefinition::class, ['id' => ModelStub::ulid('email'), 'object_type_id' => $contacts->getKey(), 'key' => 'email']);
    $reportId = ModelStub::ulid('report');

    $resolver = Mockery::mock(ReportLinkedFieldResolver::class);
    $resolver->shouldReceive('isQualified')->andReturnUsing(static fn (string $key): bool => str_contains($key, '.'));
    $resolver->shouldReceive('resolve')->andReturn(new ReportLinkedFieldBinding('contacts.email', $email, ModelStub::ulid('relationship'), (string) $contacts->getKey(), $email));
    app()->instance(ReportLinkedFieldResolver::class, $resolver);

    $objectTypes = Mockery::mock(ObjectTypeRegistry::class);
    $objectTypes->shouldReceive('find')->with((string) $contacts->getKey())->andReturn($contacts);
    app()->instance(ObjectTypeRegistry::class, $objectTypes);

    $this->read = function (array $abilities, array $definition) use ($tenant, $dealsId, $reportId): Response {
        StaticQueryConnection::install(static fn (string $sql): array => str_contains($sql, 'from "object_types"')
            ? [['id' => $dealsId, 'tenant_id' => $tenant->getKey(), 'slug' => 'deals']]
            : [['id' => $reportId, 'tenant_id' => $tenant->getKey(), 'object_type_id' => $dealsId, ...$definition]]);

        $user = AccessContext::user($tenant)->withAccessToken((new PersonalAccessToken)->forceFill(['abilities' => $abilities]));
        $request = Request::create("/api/v1/reports/{$reportId}/result");
        $request->setUserResolver(static fn (): User => $user);
        $request->setRouteResolver(static fn (): Route => (new Route('GET', 'api/v1/reports/{report}/result', []))->bind($request));

        return app(EnsureReportAbility::class)->handle($request, static fn (): Response => new Response);
    };
});

afterEach(function (): void {
    StaticQueryConnection::uninstall();
    AccessContext::forgetTenant();
    Mockery::close();
});

it('refuses a report that reads a linked object type the token is not scoped to', function (string $slot): void {
    expect(fn () => ($this->read)(['deals:read'], [$slot => 'contacts.email']))->toThrow(MissingAbilityException::class)
        ->and(($this->read)(['deals:read', 'contacts:read'], [$slot => 'contacts.email'])->getStatusCode())->toBe(200)
        ->and(($this->read)(['records:read'], [$slot => 'contacts.email'])->getStatusCode())->toBe(200)
        ->and(($this->read)(['deals:read'], [$slot => 'stage'])->getStatusCode())->toBe(200);
})->with(['group_by_field_key', 'aggregation_field_key']);
