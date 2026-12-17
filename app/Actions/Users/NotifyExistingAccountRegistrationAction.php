<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Models\User;
use App\Notifications\Users\ExistingAccountRegistrationNotification;
use App\Support\Temporal\ProcessFingerprints;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Log;

class NotifyExistingAccountRegistrationAction
{
    public function __construct(private readonly ProcessFingerprints $fingerprints) {}

    public function execute(User $account): void
    {
        $context = ['tenant_id' => $account->tenant_id, 'user_id' => $account->getKey()];

        if ($account->trashed() || $account->is_service) {
            Log::info('A registration for the address of an account that cannot sign in was answered without a notice.', $context);

            return;
        }

        $notification = new ExistingAccountRegistrationNotification;
        $notification->id = 'existing-account-registration-'.$this->fingerprints->of([(string) $account->email, Date::now()->toDateString()]);

        $account->notify($notification);

        Log::info('A registration for an already registered address was answered with a notice to the account owner.', $context);
    }
}
