<?php

declare(strict_types=1);

use App\Handlers\CustomFields\PhoneHandler;
use App\Models\FieldDefinition;
use App\Support\Engine\ValidationRegexGuard;
use Tests\Support\ModelStub;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

it('hands a phone pattern to the record validator only when the regex guard accepts it', function (): void {
    $guard = Mockery::mock(ValidationRegexGuard::class);
    $guard->shouldReceive('isUsable')->andReturnUsing(static fn (string $pattern): bool => $pattern === '/^\+?[0-9 ]+$/');
    $handler = new PhoneHandler($guard);
    $rulesFor = static fn (string $pattern): array => $handler->validationRules(ModelStub::make(FieldDefinition::class, ['id' => ModelStub::ulid('phone-field'), 'config' => ['regex' => $pattern]]));

    expect($rulesFor('/(a+)+$/'))->toBe(['string', 'max:255'])
        ->and($rulesFor('/(/'))->toBe(['string', 'max:255'])
        ->and($rulesFor('/^\+?[0-9 ]+$/'))->toBe(['string', 'max:255', 'regex:/^\+?[0-9 ]+$/']);
});
