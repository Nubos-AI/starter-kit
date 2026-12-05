<?php

declare(strict_types=1);

use App\Actions\Mail\DeliverSystemMailAction;
use App\Activities\Mail\DeliverSystemMailActivity;
use App\DTOs\Mail\SystemMailData;
use App\Exceptions\Mail\SystemMailEnvelopeRejectedException;
use App\Notifications\GroupedBulkNotification;
use App\Support\Mail\SmtpFailureClassifier;
use App\Support\Temporal\ActivityFailures;
use App\Support\Tenancy\TenantBinder;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Log;
use Temporal\Exception\Failure\ApplicationFailure;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    Log::spy();

    $config = Mockery::mock(Repository::class);
    $config->shouldReceive('get')->with('temporal.failures.message_limit')->andReturn(500);

    $this->deliverSystemMail = Mockery::mock(DeliverSystemMailAction::class);

    $this->activity = new DeliverSystemMailActivity(
        $this->deliverSystemMail,
        Mockery::mock(TenantBinder::class),
        new SmtpFailureClassifier,
        new ActivityFailures($config),
    );

    $this->mail = SystemMailData::sealed(
        new Encrypter(str_repeat('r', 32), 'aes-256-cbc'),
        null,
        'delivery-retry',
        GroupedBulkNotification::class,
        'envelope',
    );
});

afterEach(function (): void {
    Mockery::close();
});

it('gives up at once on an envelope the allowlist rejects, because no retry can open it, but keeps retrying an unknown failure', function (): void {
    $this->deliverSystemMail->shouldReceive('execute')->once()
        ->andThrow(SystemMailEnvelopeRejectedException::forClass('delivery-retry', 'Gadget'));

    try {
        $this->activity->deliverSystemMail($this->mail);
        $this->fail('The rejected envelope must fail the activity.');
    } catch (ApplicationFailure $failure) {
        expect($failure->isNonRetryable())->toBeTrue();
    }

    $this->deliverSystemMail->shouldReceive('execute')->once()->andThrow(new RuntimeException('Temporary outage.'));

    try {
        $this->activity->deliverSystemMail($this->mail);
        $this->fail('The outage must fail the activity.');
    } catch (ApplicationFailure $failure) {
        expect($failure->isNonRetryable())->toBeFalse();
    }
});
