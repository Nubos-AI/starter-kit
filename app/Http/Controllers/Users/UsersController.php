<?php

declare(strict_types=1);

namespace App\Http\Controllers\Users;

use App\Actions\Users\BulkDeleteUsersAction;
use App\Actions\Users\DeleteUserAction;
use App\Actions\Users\UpdateManagedUserAction;
use App\Enums\ExtraColumns\ExtraColumnSurface;
use App\Enums\Ui\ToastType;
use App\Enums\Users\Salutation;
use App\Exceptions\Authorization\SelfLockoutException;
use App\Http\Controllers\Abstracts\Controller;
use App\Models\User;
use App\Support\Authorization\AssignableRoleOptions;
use App\Support\Authorization\AuthorizationDirectory;
use App\Support\Authorization\PermissionOptions;
use App\Support\Http\IdentifierList;
use App\Support\Localization\SupportedLocales;
use App\Support\Teams\TenantTeamOptions;
use App\Support\Users\EmailChangeProcess;
use App\Support\Users\ManageableUserRows;
use App\Support\Users\TenantUserResolver;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class UsersController extends Controller
{
    public function __construct(
        private readonly UpdateManagedUserAction $updateManagedUser,
        private readonly DeleteUserAction $deleteUser,
        private readonly BulkDeleteUsersAction $bulkDeleteUsers,
        private readonly TenantUserResolver $tenantUserResolver,
        private readonly AssignableRoleOptions $assignableRoles,
        private readonly TenantTeamOptions $assignableTeams,
        private readonly ManageableUserRows $userRows,
        private readonly PermissionOptions $permissionOptions,
        private readonly AuthorizationDirectory $directory,
        private readonly EmailChangeProcess $emailChange,
        private readonly SupportedLocales $locales,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        $this->authorize('viewAny', User::class);

        $actingUser = $this->actingUser($request);

        return Inertia::render('users/Index', [
            'users' => $this->userRows->forActingUser($this->tenantUsers($actingUser), $actingUser),
            'roles' => $this->assignableRoles->forUser($request, $actingUser),
        ]);
    }

    public function edit(Request $request, string $user): InertiaResponse
    {
        $this->authorize('update', $target = $this->tenantUserResolver->resolve($this->actingUser($request), $user));

        $actingUser = $this->actingUser($request);

        return Inertia::render('users/Form', [
            'user' => [
                'id' => $target->getKey(),
                'salutation' => $target->salutation->value,
                'first_name' => $target->first_name,
                'last_name' => $target->last_name,
                'locale' => $target->locale,
                'email' => $target->email,
                'pending_email' => $target->open_pending_email,
                'role_ids' => $this->directory->directRoleIdsOf($target),
                'team_roles' => $this->directory->teamRolesOf($target),
                'team_ids' => $this->assignedTeamIds($target),
                'denied_permission_ids' => IdentifierList::from($this->directory->deniedPermissionIdsOf($target)),
                'status' => $target->status->value,
                'can_update_password' => $actingUser->can('updatePassword', $target),
                'can_manage_access' => !$actingUser->is($target),
                'extraColumns' => $target->extraColumnValues(ExtraColumnSurface::Form, ExtraColumnSurface::Detail),
            ],
            'salutations' => Salutation::options(),
            'locales' => $this->locales->options(),
            'roles' => $this->assignableRoles->forUser($request, $actingUser, withPermissions: true),
            'teams' => $this->assignableTeams->forUser($actingUser),
            'permissions' => $this->permissionOptions->all(),
        ]);
    }

    public function update(Request $request, string $user): RedirectResponse
    {
        $this->authorize('update', $target = $this->tenantUserResolver->resolve($this->actingUser($request), $user));

        $actingUser = $this->actingUser($request);

        try {
            $result = $this->updateManagedUser->execute($actingUser, $target, $request->all());
        } catch (SelfLockoutException $exception) {
            throw ValidationException::withMessages(['role_ids' => $exception->getMessage()]);
        }

        if ($result->requestedEmail !== null) {
            $this->emailChange->request($result->user, $result->requestedEmail);
        }

        $message = $result->isInvitationReaddressed
            ? __('i18n.backend.http.controllers.users.users_controller.user_saved_addresses_with_an_account_are_not_taken_over')
            : __('i18n.backend.http.controllers.users.users_controller.user_saved');

        Inertia::flash('toast', ['type' => ToastType::Success->value, 'message' => $message]);

        return to_route('engine.users.index');
    }

    public function destroy(Request $request, string $user): RedirectResponse
    {
        $this->authorize('delete', $target = $this->tenantUserResolver->resolve($this->actingUser($request), $user));

        try {
            $this->deleteUser->execute($target);
        } catch (SelfLockoutException $exception) {
            throw ValidationException::withMessages(['user' => $exception->getMessage()]);
        }

        Inertia::flash('toast', ['type' => ToastType::Success->value, 'message' => __('i18n.backend.http.controllers.users.users_controller.user_deleted')]);

        return to_route('engine.users.index');
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        $this->authorize('deleteAny', User::class);

        try {
            $this->bulkDeleteUsers->execute($this->actingUser($request), $request->all());
        } catch (SelfLockoutException $exception) {
            throw ValidationException::withMessages(['user' => $exception->getMessage()]);
        }

        Inertia::flash('toast', ['type' => ToastType::Success->value, 'message' => __('i18n.backend.http.controllers.users.users_controller.users_deleted')]);

        return to_route('engine.users.index');
    }

    /**
     * @return Collection<int, User>
     */
    private function tenantUsers(User $actingUser): Collection
    {
        return User::query()
            ->where('tenant_id', $actingUser->tenant_id)
            ->where('is_service', false)
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();
    }

    /**
     * @return list<string>
     */
    private function assignedTeamIds(User $user): array
    {
        return IdentifierList::from($user->teams()->pluck('teams.id')->all());
    }
}
