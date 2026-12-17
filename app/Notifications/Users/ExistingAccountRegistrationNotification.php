<?php

declare(strict_types=1);

namespace App\Notifications\Users;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ExistingAccountRegistrationNotification extends Notification
{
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
            ->subject(__('i18n.backend.notifications.users.existing_account_registration_notification.you_already_have_an_account'))
            ->line(__('i18n.backend.notifications.users.existing_account_registration_notification.someone_tried_to_register_with_this_address'))
            ->action(
                __('i18n.backend.notifications.users.existing_account_registration_notification.sign_in'),
                rtrim((string) config('app.url'), '/').route('login', [], false),
            )
            ->line(__('i18n.backend.notifications.users.existing_account_registration_notification.forgot_your_password'))
            ->line(__('i18n.backend.notifications.users.existing_account_registration_notification.if_this_was_not_you'));
    }
}
