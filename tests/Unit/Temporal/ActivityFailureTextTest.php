<?php

declare(strict_types=1);

use App\Exceptions\Webhooks\SsrfBlockedException;
use App\Support\Temporal\ActivityFailures;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

it('keeps the sql, its bindings and the database host of a failed query out of the history', function (): void {
    $config = Mockery::mock(Repository::class);
    $config->shouldReceive('get')->with('temporal.failures.message_limit')->andReturn(500);

    $driverFailure = new class('SQLSTATE[23505]: Unique violation: duplicate key value (email)=(kunde@example.test)') extends PDOException
    {
        public function __construct(string $message)
        {
            parent::__construct($message);

            $this->code = '23505';
        }
    };

    $failure = new QueryException(
        'pgsql',
        'update "users" set "pending_email" = ? where "id" = ?',
        ['kunde@example.test', '01JTESTUSER'],
        $driverFailure,
        ['host' => 'db-primary.internal', 'port' => '5432', 'database' => 'nubos'],
    );

    $compacted = (new ActivityFailures($config))->compact($failure, true);

    expect($compacted->getOriginalMessage())->toBe('QueryException: SQLSTATE[23505]')
        ->and($compacted->getOriginalMessage())->not->toContain('kunde@example.test')
        ->and($compacted->getOriginalMessage())->not->toContain('db-primary.internal');
});

it('keeps the mail server reply and the recipient of a refused mail out of the history', function (): void {
    $config = Mockery::mock(Repository::class);
    $config->shouldReceive('get')->with('temporal.failures.message_limit')->andReturn(500);

    $failures = new ActivityFailures($config);
    $reply = '550 5.1.1 <kunde@example.test>: Recipient address rejected';
    $refusal = new UnexpectedResponseException("Expected response code \"250/251/252\" but got code \"550\", with message \"{$reply}\".", 550);
    $wrapped = new RuntimeException("Mail failed: {$reply}", 0, $refusal);
    $unsent = new TransportException('Failed to authenticate on SMTP server with username "kunde@example.test".');

    expect($failures->compact($refusal, false)->getOriginalMessage())->toBe('UnexpectedResponseException: SMTP[550]')
        ->and($failures->compact($wrapped, false)->getOriginalMessage())->toBe('RuntimeException: SMTP[550]')
        ->and($failures->compact($unsent, true)->getOriginalMessage())->toBe('TransportException: SMTP[unknown]');
});

it('keeps the secret path and query of a called address out of the history', function (): void {
    $config = Mockery::mock(Repository::class);
    $config->shouldReceive('get')->with('temporal.failures.message_limit')->andReturn(500);

    $failures = new ActivityFailures($config);
    $address = 'https://hooks.example.test:8443/services/T0-path-secret?token=query-secret';
    $message = "cURL error 28: Operation timed out (see https://curl.se/libcurl/c/libcurl-errors.html) for {$address}";
    $timeout = new ConnectionException($message, 0, new ConnectException($message, new Request('POST', $address)));
    $wrapped = new RuntimeException("Delivery failed: {$message}", 0, $timeout);
    $blocked = new SsrfBlockedException('blocked', $address);

    expect($failures->compact($timeout, true)->getOriginalMessage())->toBe('ConnectionException: HTTP[28]')
        ->and($failures->compact($wrapped, true)->getOriginalMessage())->toBe('RuntimeException: HTTP[28]')
        ->and($failures->compact(new ConnectionException('Connection refused'), true)->getOriginalMessage())->toBe('ConnectionException: HTTP[unknown]')
        ->and($failures->compact($blocked, true)->getOriginalMessage())->toContain('https://hooks.example.test:8443')
        ->and($failures->compact($blocked, true)->getOriginalMessage())->not->toContain('secret');
});
