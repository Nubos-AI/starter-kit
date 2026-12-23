<?php

declare(strict_types=1);

namespace App\Support\Temporal;

use GuzzleHttp\Exception\BadResponseException;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Str;
use PDOException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Temporal\Exception\Failure\ApplicationFailure;
use Throwable;

class FailureText
{
    public static function of(Throwable $failure): string
    {
        $databaseFailure = self::causeOf($failure, [QueryException::class, PDOException::class]);

        if ($databaseFailure instanceof Throwable) {
            return 'SQLSTATE['.self::sqlStateOf($databaseFailure).']';
        }

        $mailFailure = self::causeOf($failure, [TransportExceptionInterface::class]);

        if ($mailFailure instanceof Throwable) {
            return 'SMTP['.self::smtpCodeOf($mailFailure).']';
        }

        $httpFailure = self::causeOf($failure, [ConnectionException::class, TransferException::class]);

        if ($httpFailure instanceof Throwable) {
            return 'HTTP['.self::httpCodeOf($httpFailure).']';
        }

        if ($failure instanceof ApplicationFailure) {
            return $failure->getOriginalMessage();
        }

        return self::withoutAddressDetails(Str::of($failure->getMessage())->before("\n")->trim()->value());
    }

    public static function withoutAddressDetails(string $text): string
    {
        return (string) preg_replace(
            '~\b([a-z][a-z0-9+.\-]*://)(?:[^\s/?\#]*@)?(\[[0-9a-f:.]+\]|[^\s/?\#:]*)(:\d+\b)?\S*?(?=["\'`).,;:]*(?:\s|\z))~i',
            '$1$2$3',
            $text,
        );
    }

    /**
     * @param  list<class-string<Throwable>>  $types
     */
    private static function causeOf(Throwable $failure, array $types): ?Throwable
    {
        for ($cause = $failure; $cause instanceof Throwable; $cause = $cause->getPrevious()) {
            foreach ($types as $type) {
                if ($cause instanceof $type) {
                    return $cause;
                }
            }
        }

        return null;
    }

    private static function sqlStateOf(Throwable $failure): string
    {
        $code = (string) $failure->getCode();

        return preg_match('/\A[0-9A-Z]{5}\z/', $code) === 1 ? $code : 'unknown';
    }

    private static function smtpCodeOf(Throwable $failure): string
    {
        $code = (string) $failure->getCode();

        return $failure instanceof UnexpectedResponseException && preg_match('/\A[2-5][0-9]{2}\z/', $code) === 1 ? $code : 'unknown';
    }

    private static function httpCodeOf(Throwable $failure): string
    {
        if ($failure instanceof BadResponseException) {
            return (string) $failure->getResponse()->getStatusCode();
        }

        return preg_match('/\AcURL error (\d{1,3})\b/', $failure->getMessage(), $matches) === 1 ? $matches[1] : 'unknown';
    }
}
