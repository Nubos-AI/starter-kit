<?php

declare(strict_types=1);

use App\Support\Engine\BulkBatchReport;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

it('never stores more failing rows than the cap and only counts the rest, however many batches arrive', function (): void {
    $stored = [];
    $omitted = 0;

    foreach (range(1, 40) as $batch) {
        [$stored, $overflow] = BulkBatchReport::appendWithinCap(
            $stored,
            array_map(static fn (int $row): array => ['recordId' => "r{$batch}-{$row}", 'message' => 'failed'], range(1, 7)),
            25,
        );

        $omitted += $overflow;

        expect(count($stored))->toBeLessThanOrEqual(25);
    }

    expect($stored)->toHaveCount(25)
        ->and($stored[0]['recordId'])->toBe('r1-1')
        ->and($omitted)->toBe(40 * 7 - 25);
});
