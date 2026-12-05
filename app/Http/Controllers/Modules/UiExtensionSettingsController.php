<?php

declare(strict_types=1);

namespace App\Http\Controllers\Modules;

use App\Actions\Modules\UpdateUiExtensionSettingsAction;
use App\Enums\Ui\ToastType;
use App\Http\Controllers\Abstracts\Controller;
use App\Models\UiExtensionSetting;
use App\Support\Authorization\TenantRoleOptions;
use App\Support\Modules\UiExtensionPoints;
use App\Support\Modules\UiExtensionSettings;
use App\Support\Modules\UiModuleRegistry;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class UiExtensionSettingsController extends Controller
{
    public function __construct(
        private readonly UiModuleRegistry $modules,
        private readonly UiExtensionSettings $settings,
        private readonly UiExtensionPoints $points,
        private readonly TenantRoleOptions $roles,
        private readonly UpdateUiExtensionSettingsAction $updateSettings,
    ) {}

    /**
     * @throws AuthorizationException
     */
    public function edit(Request $request): Response
    {
        $this->authorize('viewAny', UiExtensionSetting::class);

        $user = $this->actingUser($request);
        $stored = $this->settings->current();

        return Inertia::render('uiExtensions/Edit', [
            'contributions' => array_map(function (array $extension) use ($stored): array {
                $setting = $stored[$extension['id']] ?? null;
                $point = $this->points->describe((string) $extension['point']);

                return [
                    'id' => $extension['id'],
                    'module' => $extension['moduleLabel'],
                    'point' => $extension['point'],
                    'pointLabel' => $point['label'],
                    'pointHint' => $point['hint'],
                    'area' => $point['area'],
                    'label' => $extension['label'],
                    'order' => $extension['order'],
                    'isEnabled' => $setting->is_enabled ?? true,
                    'position' => $setting?->position,
                    'roleIds' => $setting->role_ids ?? [],
                ];
            }, $this->modules->contributions($user)),
            'areas' => $this->points->areas(),
            'roleOptions' => $this->roles->all(),
            'canUpdate' => $user->can('update', UiExtensionSetting::class),
        ]);
    }

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     * @throws Throwable
     */
    public function update(Request $request): RedirectResponse
    {
        $this->authorize('update', UiExtensionSetting::class);

        $this->updateSettings->execute($this->actingUser($request), $request->only('settings'));

        Inertia::flash('toast', ['type' => ToastType::Success->value, 'message' => __('i18n.backend.http.controllers.modules.ui_extension_settings_controller.saved')]);

        return back();
    }
}
