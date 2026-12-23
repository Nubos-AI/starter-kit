<?php

declare(strict_types=1);

namespace App\Actions\Mail;

use App\DTOs\Mail\SystemMailData;
use App\DTOs\Mail\SystemMailEnvelope;
use App\Exceptions\Mail\SystemMailEnvelopeRejectedException;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Mail\Mailable;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Traits\Localizable;
use ReflectionClass;
use UnexpectedValueException;

class DeliverSystemMailAction
{
    use Localizable;

    /**
     * @var list<string>
     */
    private array $behaviourMethods = [
        '__call',
        '__callStatic',
        '__destruct',
        '__get',
        '__invoke',
        '__isset',
        '__serialize',
        '__set',
        '__toString',
        '__unserialize',
        '__unset',
        '__wakeup',
    ];

    public function __construct(
        private readonly Encrypter $encrypter,
        private readonly MailChannel $mailChannel,
        private readonly Mailer $mailer,
        private readonly Repository $config,
    ) {}

    /**
     * @throws SystemMailEnvelopeRejectedException
     * @throws UnexpectedValueException
     */
    public function execute(SystemMailData $mail): void
    {
        $serialized = $mail->unsealedEnvelope($this->encrypter);
        $envelope = unserialize($serialized, ['allowed_classes' => $this->allowedClassesIn($mail, $serialized)]);

        if (!$envelope instanceof SystemMailEnvelope) {
            throw new UnexpectedValueException("The sealed system mail \"{$mail->deliveryKey}\" holds no mail envelope.");
        }

        if ($envelope->mailable instanceof Mailable) {
            $envelope->mailable->locale($envelope->locale)->send($this->mailer);

            return;
        }

        $notification = $envelope->notification;

        if (!$notification instanceof Notification) {
            throw new UnexpectedValueException("The sealed system mail \"{$mail->deliveryKey}\" holds neither a notification nor a mailable.");
        }

        $this->withLocale($envelope->locale, fn () => $this->mailChannel->send($envelope->notifiable, $notification));
    }

    /**
     * @return list<string>
     *
     * @throws SystemMailEnvelopeRejectedException
     */
    private function allowedClassesIn(SystemMailData $mail, string $serialized): array
    {
        $classes = $this->classNamesIn($serialized);

        foreach ($classes as $class) {
            if (!$this->isAllowedClass($class)) {
                throw SystemMailEnvelopeRejectedException::forClass($mail->deliveryKey, $class);
            }
        }

        return $classes;
    }

    /**
     * @return list<string>
     */
    private function classNamesIn(string $serialized): array
    {
        $classes = [];
        $offset = 0;
        $length = strlen($serialized);

        while ($offset < $length) {
            if (!preg_match('/\G(?:s:(\d+):"|[OC]:\d+:"([^"]+)"|E:\d+:"([^":]+):)/', $serialized, $match, PREG_UNMATCHED_AS_NULL, $offset)) {
                $offset++;

                continue;
            }

            $offset += strlen($match[0]);

            if ($match[1] !== null) {
                $offset += (int) $match[1];

                continue;
            }

            $classes[] = $match[2] ?? $match[3];
        }

        return array_values(array_unique($classes));
    }

    private function isAllowedClass(string $class): bool
    {
        if ($class === SystemMailEnvelope::class || is_a($class, Notification::class, true) || is_a($class, Mailable::class, true)) {
            return true;
        }

        if (in_array($class, (array) $this->config->get('mail.system_delivery.envelope_classes'), true)) {
            return true;
        }

        return enum_exists($class) || $this->isDataOnlyClass($class);
    }

    private function isDataOnlyClass(string $class): bool
    {
        if (!class_exists($class)) {
            return false;
        }

        $reflection = new ReflectionClass($class);

        if (!$reflection->isReadOnly() || $reflection->isInternal()) {
            return false;
        }

        foreach ($this->behaviourMethods as $method) {
            if ($reflection->hasMethod($method)) {
                return false;
            }
        }

        return true;
    }
}
