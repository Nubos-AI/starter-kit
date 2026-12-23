<?php

declare(strict_types=1);

namespace App\Notifications\Users;

use Carbon\CarbonInterface;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ConfirmEmailChangeNotification extends Notification
{
    public function __construct(
        public string $token,
        public CarbonInterface $expiresAt,
    ) {
        $this->locale((string) config('app.user_locale'));
    }

    /**
     * @return array<int, string>
     */
    public function via(mixed $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('i18n.backend.notifications.users.confirm_email_change_notification.confirm_your_new_email_address'))
            ->line(__('i18n.backend.notifications.users.confirm_email_change_notification.this_address_should_become_the_new_address_of_an_account'))
            ->action(__('i18n.backend.notifications.users.confirm_email_change_notification.confirm_new_email_address'), $this->confirmationUrl())
            ->line(__('i18n.backend.notifications.users.confirm_email_change_notification.the_link_is_valid_until', ['value1' => $this->expiresAt->isoFormat('L'), 'value2' => $this->expiresAt->isoFormat('LT')]))
            ->line(__('i18n.backend.notifications.users.confirm_email_change_notification.if_you_did_not_request_this_change'));
    }

    private function confirmationUrl(): string
    {
        return rtrim((string) config('app.url'), '/').route('email-change.show', ['token' => $this->token], absolute: false);
    }
}
