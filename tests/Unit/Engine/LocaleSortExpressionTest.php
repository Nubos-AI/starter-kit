<?php

declare(strict_types=1);

use App\Models\FieldDefinition;
use App\Support\Engine\IndexRegistry;
use Tests\Support\ModelStub;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

it('renders a regional locale into the translatable sort expression and rejects a locale outside the allowlist', function (): void {
    $registry = new IndexRegistry;
    $field = ModelStub::make(FieldDefinition::class, ['object_type_id' => ModelStub::ulid('object-type'), 'key' => 'title']);

    expect($registry->localeSortExpression('title', 'en_GB', 'de'))->toBe("COALESCE(data->'title'->>'en_GB', data->'title'->>'de')")
        ->and($registry->indexNameForLocale($field, 'en_GB', 'de'))->toEndWith('_title_en_gb_de')
        ->and(fn () => $registry->localeSortExpression('title', 'en-GB'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $registry->localeSortExpression('title', "de'; --"))->toThrow(InvalidArgumentException::class);
});
