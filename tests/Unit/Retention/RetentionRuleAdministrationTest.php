<?php

declare(strict_types=1);

use App\Actions\Retention\ApproveRetentionRuleAction;
use App\Actions\Retention\SaveRetentionRuleAction;
use App\Contracts\Retention\RetentionCategoryInterface;
use App\Enums\Retention\RetentionMode;
use App\Models\RetentionRule;
use App\Models\User;
use App\Support\Retention\RetentionCategories;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\AccessContext;
use Tests\Support\Doubles\StaticQueryConnection;
use Tests\Support\ModelStub;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    Carbon::setTestNow('2027-01-10 09:00:00');

    $this->tenant = AccessContext::tenant();
    $this->actor = ModelStub::make(User::class, ['id' => ModelStub::ulid('approver'), 'tenant_id' => $this->tenant->getKey()]);
    $this->writes = [];
    $this->existing = [];

    $this->connection = StaticQueryConnection::install(fn (string $sql): array => str_contains($sql, 'from "retention_rules"') ? array_values($this->existing) : [], function (string $sql, array $bindings): int {
        $this->writes[] = ['sql' => $sql, 'bindings' => $bindings];

        return 1;
    });

    app()->instance(RetentionCategories::class, new RetentionCategories([new class implements RetentionCategoryInterface
    {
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
            return [RetentionMode::Anonymize];
        }

        public function expiredKeys(CarbonInterface $cutoff, ?string $afterKey, int $limit): array
        {
            return [];
        }

        public function apply(RetentionMode $mode, array $keys): void {}
    }]));
});

afterEach(function (): void {
    StaticQueryConnection::uninstall();
    AccessContext::forgetTenant();
    Carbon::setTestNow();
});

it('refuses a rule for an unknown category, a mode the category cannot apply, or without period and legal basis', function (array $input, string $field): void {
    try {
        app(SaveRetentionRuleAction::class)->execute($this->actor, $input);
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey($field)
            ->and($this->writes)->toBe([]);

        return;
    }

    $this->fail('An invalid retention rule was saved.');
})->with([
    'unknown category' => [['category' => 'charge.everything', 'mode' => 'anonymize', 'retain_days' => 365, 'legal_basis' => 'Art. 17 DSGVO', 'is_enabled' => true], 'category'],
    'unsupported mode' => [['category' => 'crm.bookings', 'mode' => 'delete', 'retain_days' => 365, 'legal_basis' => 'Art. 17 DSGVO', 'is_enabled' => true], 'mode'],
    'no period' => [['category' => 'crm.bookings', 'mode' => 'anonymize', 'legal_basis' => 'Art. 17 DSGVO', 'is_enabled' => true], 'retain_days'],
    'no legal basis' => [['category' => 'crm.bookings', 'mode' => 'anonymize', 'retain_days' => 365, 'is_enabled' => true], 'legal_basis'],
]);

it('withdraws the approval of a rule whenever it is changed', function (): void {
    $this->existing = [[
        'id' => ModelStub::ulid('rule'),
        'tenant_id' => (string) $this->tenant->getKey(),
        'approved_by' => ModelStub::ulid('earlier-approver'),
        'category' => 'crm.bookings',
        'is_enabled' => true,
        'mode' => 'anonymize',
        'retain_days' => 365,
        'legal_basis' => 'Art. 17 DSGVO',
        'approved_at' => '2027-01-01 09:00:00',
    ]];

    $rule = app(SaveRetentionRuleAction::class)->execute($this->actor, ['category' => 'crm.bookings', 'mode' => 'anonymize', 'retain_days' => 30, 'legal_basis' => 'Art. 17 DSGVO', 'is_enabled' => true]);

    expect($rule->approved_at)->toBeNull()
        ->and($rule->approved_by)->toBeNull()
        ->and($rule->retain_days)->toBe(30)
        ->and(implode(' ', $this->connection->writtenSqlOf('retention_rules')))->toContain('"approved_at" = ?');
});

it('records who approved a rule and when', function (): void {
    $rule = ModelStub::make(RetentionRule::class, [
        'id' => ModelStub::ulid('rule'),
        'tenant_id' => (string) $this->tenant->getKey(),
        'category' => 'crm.bookings',
        'is_enabled' => true,
        'mode' => 'anonymize',
        'retain_days' => 365,
        'legal_basis' => 'Art. 17 DSGVO',
    ]);

    $approved = app(ApproveRetentionRuleAction::class)->execute($this->actor, $rule);

    expect($approved->approved_by)->toBe(ModelStub::ulid('approver'))
        ->and($approved->approved_at?->toIso8601ZuluString())->toBe('2027-01-10T09:00:00Z');
});
