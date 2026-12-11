<?php

declare(strict_types=1);

namespace App\Http\Controllers\Notifications;

use App\Actions\Notifications\UpdateNotificationPreferencesAction;
use App\Http\Controllers\Abstracts\Controller;
use App\Models\NotificationTypeDefault;
use App\Models\TenantSetting;
use App\Traits\Http\RespondsWithValidationErrors;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class NotificationPreferencesController extends Controller
{
    use RespondsWithValidationErrors;

    public function __construct(private readonly UpdateNotificationPreferencesAction $action) {}

    public function update(Request $request): RedirectResponse|JsonResponse
    {
        $this->authorize('useOwnAccount', $this->actingUser($request));

        $user = $this->actingUser($request);
        $viaInertia = $request->hasHeader('X-Inertia');

        try {
            $state = $this->action->execute($user, $request->all());
        } catch (ValidationException $exception) {
            return $this->validationOutcome($exception, $viaInertia);
        }

        if ($viaInertia) {
            return back();
        }

        return new JsonResponse([
            'frequency' => $state->frequency?->value,
            'hour' => $state->hour,
        ]);
    }

    public function updateTenantDefaults(Request $request): RedirectResponse|JsonResponse
    {
        $this->authorize('manageNotificationDefaults', TenantSetting::class);

        $user = $this->actingUser($request);
        $viaInertia = $request->hasHeader('X-Inertia');

        try {
            $defaults = $this->action->writeTenantDefaults($user, $request->all());
        } catch (ValidationException $exception) {
            return $this->validationOutcome($exception, $viaInertia);
        }

        if ($viaInertia) {
            return back();
        }

        return new JsonResponse([
            'defaults' => array_map(fn (NotificationTypeDefault $default): array => [
                'type' => $default->type,
                'channel' => $default->channel->value,
                'enabled' => $default->enabled,
                'delivery_mode' => $default->delivery_mode->value,
            ], $defaults),
        ]);
    }

    /**
     * @throws ValidationException
     */
    private function validationOutcome(ValidationException $exception, bool $viaInertia): JsonResponse
    {
        if ($viaInertia) {
            throw $exception;
        }

        return $this->validationResponse($exception);
    }
}
