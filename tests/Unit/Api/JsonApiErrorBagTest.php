<?php

declare(strict_types=1);

use App\Enums\Api\ApiErrorCode;
use App\Support\Api\JsonApiErrorBag;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

it('points every validation error at its member of the json api document whatever form its key has', function (): void {
    $response = JsonApiErrorBag::perField(422, ApiErrorCode::ValidationFailed, [
        'data' => ['missing envelope'],
        'data.attributes' => ['missing attributes'],
        'data.attributes.version' => ['missing version'],
        'data.attributes.data.email' => ['bad nested email'],
        'deletionReason' => ['missing reason'],
        'data.email' => ['bad record field'],
    ]);

    expect(data_get($response->getData(true), 'errors.*.source.pointer'))->toBe([
        '/data',
        '/data/attributes',
        '/data/attributes/version',
        '/data/attributes/data/email',
        '/data/attributes/deletionReason',
        '/data/attributes/data/email',
    ]);
});
