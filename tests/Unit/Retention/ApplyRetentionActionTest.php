<?php

declare(strict_types=1);

use App\Actions\Retention\ApplyRetentionAction;
use App\Contracts\Retention\RetentionCategoryInterface;
use App\DTOs\Retention\RetentionRuleData;
use App\Enums\Retention\RetentionMode;
use App\Exceptions\Retention\RetentionModeUnsupportedException;
use App\Support\Retention\RetentionLegalHolds;
use App\Support\Retention\RetentionRules;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Tests\Support\AccessContext;
use Tests\Support\Doubles\StaticQueryConnection;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    Carbon::setTestNow('2026-12-20 04:00:00');
    config(['retention.batch_size' => 2]);

    AccessContext::tenant();

    $this->connection = StaticQueryConnection::install(static fn (): array => [], static fn (): int => 1);
    $this->rules = Mockery::mock(RetentionRules::class);
    $this->holds = Mockery::mock(RetentionLegalHolds::class);
    $this->holds->allows('heldAmong')->andReturnUsing(static fn (string $category, string $subjectType, array $keys): array => array_values(array_intersect($keys, ['b'])));
    $this->category = new class implements RetentionCategoryInterface
    {
        /**
         * @var list<string>
         */
        public array $keys = ['a', 'b', 'c', 'd', 'e'];

        /**
         * @var list<list<string>>
         */
        public array $applied = [];

        public ?CarbonInterface $cutoff = null;

        /**
         * @var list<string>
         */
        public array $failingKeys = [];

        public function key(): string
        {
            return 'crm.bookings';
        }

        public function subjectType(): string
        {
            return 'crm_booking';
        }

        public function modes(): array
        {
            return [RetentionMode::Anonymize, RetentionMode::Delete];
        }

        public function expiredKeys(CarbonInterface $cutoff, ?string $afterKey, int $limit): array
        {
            $this->cutoff = $cutoff;
            $after = array_values(array_filter($this->keys, static fn (string $key): bool => $afterKey === null || $key > $afterKey));

            return array_slice($after, 0, $limit);
        }

        public function apply(RetentionMode $mode, array $keys): void
        {
            if (array_intersect($keys, $this->failingKeys) !== []) {
                throw new RuntimeException('provider down');
            }

            $this->applied[] = $keys;
        }
    };
    $this->action = fn (): ApplyRetentionAction => new ApplyRetentionAction($this->rules, $this->holds);
});

afterEach(function (): void {
    StaticQueryConnection::uninstall();
    AccessContext::forgetTenant();
    Carbon::setTestNow();
});

it('counts what a dry run would process and what a legal hold protects without touching a record', function (): void {
    $this->rules->allows('for')->with('crm.bookings')->andReturn(new RetentionRuleData('crm.bookings', RetentionMode::Anonymize, 365, false));

    $run = ($this->action)()->execute($this->category, true);

    expect($this->category->applied)->toBe([])
        ->and($this->category->cutoff?->toDateTimeString())->toBe('2025-12-20 04:00:00')
        ->and($run?->is_dry_run)->toBeTrue()
        ->and($run?->matched_count)->toBe(5)
        ->and($run?->held_count)->toBe(1)
        ->and($run?->processed_count)->toBe(0);
});

it('never runs a rule that has not been approved', function (): void {
    $this->rules->allows('for')->andReturn(new RetentionRuleData('crm.bookings', RetentionMode::Delete, 30, false));

    expect(($this->action)()->execute($this->category, false))->toBeNull()
        ->and($this->category->applied)->toBe([])
        ->and($this->connection->writtenStatements)->toBe([]);
});

it('never runs a category without a retention period', function (): void {
    $this->rules->allows('for')->andReturn(new RetentionRuleData('crm.bookings', RetentionMode::Delete, null, true));

    expect(($this->action)()->execute($this->category, true))->toBeNull()
        ->and($this->category->applied)->toBe([]);
});

it('works through an approved rule in batches, spares held records and carries on after a failing batch', function (): void {
    $this->rules->allows('for')->andReturn(new RetentionRuleData('crm.bookings', RetentionMode::Anonymize, 365, true));
    $this->category->failingKeys = ['c'];

    $run = ($this->action)()->execute($this->category, false);

    expect($this->category->applied)->toBe([['a'], ['e']])
        ->and($run?->matched_count)->toBe(5)
        ->and($run?->held_count)->toBe(1)
        ->and($run?->processed_count)->toBe(2)
        ->and($run?->failed_count)->toBe(2)
        ->and($run?->mode)->toBe(RetentionMode::Anonymize);
});

it('refuses a mode the category cannot carry out', function (): void {
    $this->rules->allows('for')->andReturn(new RetentionRuleData('crm.bookings', RetentionMode::Restrict, 30, true));

    ($this->action)()->execute($this->category, false);
})->throws(RetentionModeUnsupportedException::class);
