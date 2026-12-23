<?php

declare(strict_types=1);

use App\Actions\Users\IssueInvitationAction;
use App\Actions\Users\IssueInvitationTokenAction;
use App\Actions\Users\SendUserInvitationAction;
use App\Activities\Users\UserInvitationActivity;
use App\Contracts\Outbox\OutboxWriter;
use App\DTOs\Outbox\OutboxSubject;
use App\DTOs\Users\UserInvitationData;
use App\Enums\Outbox\OutboxTopic;
use App\Models\User;
use App\Support\Temporal\ActivityFailures;
use App\Support\Temporal\ProcessStepRunner;
use App\Support\Tenancy\TenantBinder;
use App\Support\Tenancy\TenantPersonResolver;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Tests\Support\AccessContext;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    $this->tenant = AccessContext::tenant();
    $this->invitee = AccessContext::user($this->tenant, ['email' => 'invitee@example.test', 'invitation_token_hash' => 'old-hash'], 'invitee');
});

afterEach(function (): void {
    AccessContext::forgetTenant();
    Mockery::close();
});

it('loads the invitee of an invitation step as a member of the tenant of the workflow', function (): void {
    $userId = (string) $this->invitee->getKey();
    $tenantId = (string) $this->tenant->getKey();
    $persons = Mockery::mock(TenantPersonResolver::class);
    $persons->shouldReceive('requireMemberById')
        ->once()
        ->with($tenantId, $userId)
        ->andThrow((new ModelNotFoundException)->setModel(User::class, [$userId]));

    $activity = new UserInvitationActivity(
        Mockery::mock(IssueInvitationTokenAction::class),
        Mockery::mock(SendUserInvitationAction::class),
        new ProcessStepRunner(new ActivityFailures(Mockery::mock(Repository::class))),
        new TenantBinder,
        Mockery::mock(Encrypter::class),
        $persons,
    );

    expect(fn () => $activity->issueInvitationToken(new UserInvitationData($tenantId, $userId, 'Inviter')))
        ->toThrow(ModelNotFoundException::class);
});

it('hands an invitation to the outbox without issuing or storing any invitation token', function (): void {
    $recordedTopic = null;
    $recordedTenantId = null;
    $recordedSubject = null;
    $recordedPayload = [];
    $outbox = Mockery::mock(OutboxWriter::class);
    $outbox->shouldReceive('record')
        ->once()
        ->andReturnUsing(function (string $topic, string $tenantId, OutboxSubject $subject, array $payload) use (&$recordedTopic, &$recordedTenantId, &$recordedSubject, &$recordedPayload): void {
            $recordedTopic = $topic;
            $recordedTenantId = $tenantId;
            $recordedSubject = $subject;
            $recordedPayload = $payload;
        });

    $inviter = AccessContext::user($this->tenant, ['first_name' => 'Ina', 'last_name' => 'Viter', 'email' => 'inviter@example.test'], 'inviter');

    (new IssueInvitationAction($outbox))->execute($this->invitee, $inviter);

    expect($recordedTopic)->toBe(OutboxTopic::UserInvitationRequested->value)
        ->and($recordedTenantId)->toBe((string) $this->tenant->getKey())
        ->and($recordedSubject?->id)->toBe((string) $this->invitee->getKey())
        ->and(array_keys($recordedPayload))->toBe(['inviter_name', 'invitation_key'])
        ->and($this->invitee->invitation_token_hash)->toBe('old-hash')
        ->and($this->invitee->isDirty())->toBeFalse();
});
