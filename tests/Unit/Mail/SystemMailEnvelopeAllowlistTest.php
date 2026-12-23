<?php

declare(strict_types=1);

use App\Actions\Mail\DeliverSystemMailAction;
use App\DTOs\Approvals\ApprovalEscalationResultData;
use App\DTOs\Mail\SystemMailData;
use App\DTOs\Mail\SystemMailEnvelope;
use App\Enums\Approvals\ApprovalEscalationType;
use App\Exceptions\Mail\SystemMailEnvelopeRejectedException;
use App\Notifications\GroupedBulkNotification;
use App\Support\Engine\BulkBatchReport;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Encryption\Encrypter;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Channels\MailChannel;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    $this->encrypter = new Encrypter(str_repeat('k', 32), 'aes-256-cbc');

    $config = Mockery::mock(Repository::class);
    $config->shouldReceive('get')->with('mail.system_delivery.envelope_classes')->andReturn([
        'App\\',
        'Nubos\\',
        CarbonImmutable::class,
        AnonymousNotifiable::class,
    ]);

    $this->mailChannel = Mockery::mock(MailChannel::class);

    $this->action = new DeliverSystemMailAction($this->encrypter, $this->mailChannel, Mockery::mock(Mailer::class), $config);

    $this->sealedMail = fn (SystemMailEnvelope $envelope): SystemMailData => SystemMailData::sealed(
        $this->encrypter,
        null,
        'delivery-allowlist',
        GroupedBulkNotification::class,
        serialize($envelope),
    );
});

afterEach(function (): void {
    Mockery::close();
});

it('opens enums, data-only readonly classes and listed classes but refuses any other application class even under a listed namespace', function (): void {
    $this->mailChannel->shouldReceive('send')->once();

    $this->action->execute(($this->sealedMail)(new SystemMailEnvelope(
        'de',
        [
            (new AnonymousNotifiable)->route('mail', 'owner@example.test'),
            CarbonImmutable::parse('2026-11-30T10:00:00Z'),
            new ApprovalEscalationResultData(ApprovalEscalationType::Delegate),
        ],
        new GroupedBulkNotification(3, 'companies'),
    )));

    $gadget = ($this->sealedMail)(new SystemMailEnvelope('de', new BulkBatchReport, new GroupedBulkNotification(3, 'companies')));

    $foreign = ($this->sealedMail)(new SystemMailEnvelope('de', new ArrayObject(['gadget']), new GroupedBulkNotification(3, 'companies')));

    expect(fn () => $this->action->execute($gadget))->toThrow(SystemMailEnvelopeRejectedException::class)
        ->and(fn () => $this->action->execute($foreign))->toThrow(SystemMailEnvelopeRejectedException::class);
});

it('delivers a mail whose user-entered text only looks like a serialized class and still refuses a real foreign object beside it', function (): void {
    $lookalikeName = 'O:1:"x" E:7:"Gadget:Run" C:3:"Foo":0:{} Müller';

    $this->mailChannel->shouldReceive('send')->once()->withArgs(
        fn (AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === [$lookalikeName => 'buyer@example.test'],
    );

    $this->action->execute(($this->sealedMail)(new SystemMailEnvelope(
        'de',
        (new AnonymousNotifiable)->route('mail', [$lookalikeName => 'buyer@example.test']),
        new GroupedBulkNotification(3, 'companies'),
    )));

    $gadget = ($this->sealedMail)(new SystemMailEnvelope(
        'de',
        [$lookalikeName, new BulkBatchReport],
        new GroupedBulkNotification(3, 'companies'),
    ));

    expect(fn () => $this->action->execute($gadget))->toThrow(SystemMailEnvelopeRejectedException::class);
});
