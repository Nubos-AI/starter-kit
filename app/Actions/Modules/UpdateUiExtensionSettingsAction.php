<?php

declare(strict_types=1);

namespace App\Actions\Modules;

use App\Models\UiExtensionSetting;
use App\Models\User;
use App\Support\Authorization\RoleInputRules;
use App\Support\Modules\UiModuleRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class UpdateUiExtensionSettingsAction
{
    private int $maximumPosition = 100_000;

    public function __construct(
        private readonly UiModuleRegistry $modules,
        private readonly RoleInputRules $roleRules,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     * @throws Throwable
     */
    public function execute(User $actor, array $data): int
    {
        $roleRules = $this->roleRules->roleIds('nullable');

        /** @var array{settings: list<array{extension_id: string, is_enabled: bool, position?: int|null, role_ids?: list<string>|null}>} $validated */
        $validated = Validator::make($data, [
            'settings' => ['required', 'array'],
            'settings.*' => ['array:extension_id,is_enabled,position,role_ids'],
            'settings.*.extension_id' => ['required', 'string', 'distinct', Rule::in(array_column($this->modules->contributions($actor), 'id'))],
            'settings.*.is_enabled' => ['required', 'boolean'],
            'settings.*.position' => ['nullable', 'integer', 'min:0', "max:{$this->maximumPosition}"],
            'settings.*.role_ids' => $roleRules['role_ids'],
            'settings.*.role_ids.*' => $roleRules['role_ids.*'],
        ])->validate();

        $saved = DB::transaction(function () use ($validated): int {
            foreach ($validated['settings'] as $setting) {
                $roleIds = array_values(array_unique($setting['role_ids'] ?? []));

                UiExtensionSetting::query()->updateOrCreate(
                    ['extension_id' => $setting['extension_id']],
                    [
                        'is_enabled' => $setting['is_enabled'],
                        'position' => $setting['position'] ?? null,
                        'role_ids' => $roleIds === [] ? null : $roleIds,
                    ],
                );
            }

            return count($validated['settings']);
        });

        Log::info('UI extension settings updated.', ['tenant_id' => $actor->tenant_id, 'actor_id' => $actor->getKey(), 'settings' => $saved]);

        return $saved;
    }
}
