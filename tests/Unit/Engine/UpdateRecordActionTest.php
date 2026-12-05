<?php

declare(strict_types=1);

use App\Actions\Engine\UpdateRecordAction;
use App\Exceptions\StaleRecordException;
use App\Models\CustomRecord;
use Tests\Support\AccessContext;
use Tests\Support\ModelStub;
use Tests\Support\QueryShape;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

afterEach(function (): void {
    AccessContext::forgetTenant();
});

it('refuses an update whose version is ahead of the loaded record before it checks, merges or writes anything', function (): void {
    $tenant = AccessContext::tenant();
    AccessContext::actAs(AccessContext::user($tenant));
    $record = ModelStub::make(CustomRecord::class, [
        'tenant_id' => $tenant->getKey(),
        'object_type_id' => ModelStub::ulid('people'),
        'version' => 5,
        'data' => ['name' => 'Alt'],
    ]);
    $thrown = null;

    $attempt = QueryShape::attemptedBy(static function () use ($record, &$thrown): void {
        try {
            app(UpdateRecordAction::class)->execute($record, ['version' => 6, 'data' => ['name' => 'Neu']]);
        } catch (StaleRecordException $exception) {
            $thrown = $exception;
        }
    });

    expect($thrown)->toBeInstanceOf(StaleRecordException::class)
        ->and($attempt)->toBeNull();
});
