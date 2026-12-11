<?php

declare(strict_types=1);

use App\Actions\Preferences\UpdateUserPreferencesAction;
use App\Support\Preferences\PreferencePolicyResolver;
use App\Support\Preferences\PreferenceSchema;
use Tests\Support\AccessContext;
use Tests\Support\QueryShape;
use Tests\Support\SchemaShape;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    $this->migration = 'database/migrations/0001_01_01_000085_alter_user_preferences_unique_to_tenant_and_user.php';
});

afterEach(function (): void {
    AccessContext::forgetTenant();
    Mockery::close();
});

it('keeps one preference row per user and tenant instead of one per user across all tenants', function (): void {
    $up = SchemaShape::ofMigration($this->migration);
    $down = SchemaShape::ofMigration($this->migration, 'down');

    expect($up->has('drop constraint "user_preferences_user_id_unique"'))->toBeTrue()
        ->and($up->statementMatching('add constraint "unq_user_preferences_tenant_user" unique ("tenant_id", "user_id")'))->not->toBeNull()
        ->and($down->has('drop constraint "unq_user_preferences_tenant_user"'))->toBeTrue()
        ->and($down->statementMatching('add constraint "user_preferences_user_id_unique" unique ("user_id")'))->not->toBeNull();
});

it('stores a preference of a user working in a second tenant under the active tenant without colliding with the home tenant row', function (): void {
    $home = AccessContext::tenant('home-tenant');
    $user = AccessContext::user($home);
    $active = AccessContext::tenant('active-tenant');

    $schema = Mockery::mock(PreferenceSchema::class);
    $schema->shouldReceive('rules')->andReturn(['settings' => ['array']]);
    $policies = Mockery::mock(PreferencePolicyResolver::class);
    $policies->shouldReceive('forUser')->andReturn([]);
    $policies->shouldReceive('filterSlice')->andReturnUsing(static fn (array $policy, mixed $scope, array $slice): array => $slice);

    $attempted = QueryShape::attemptedBy(fn () => (new UpdateUserPreferencesAction($schema, $policies))->execute($user, ['settings' => ['cards_collapsed' => true]]));

    expect($attempted)->not->toBeNull()
        ->and($attempted->sql)->toContain('insert into "user_preferences"')
        ->and($attempted->sql)->toContain('on conflict do nothing')
        ->and($attempted->hasBinding((string) $active->getKey()))->toBeTrue()
        ->and($attempted->hasBinding((string) $home->getKey()))->toBeFalse()
        ->and($attempted->hasBinding((string) $user->getKey()))->toBeTrue();
});
