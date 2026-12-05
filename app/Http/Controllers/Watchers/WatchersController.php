<?php

declare(strict_types=1);

namespace App\Http\Controllers\Watchers;

use App\Actions\Records\SyncRecordWatchersAction;
use App\Enums\Authorization\ObjectTypeAbility;
use App\Enums\Watchers\WatcherSource;
use App\Http\Controllers\Abstracts\Controller;
use App\Http\Resources\WatcherResource;
use App\Models\CustomRecord;
use App\Models\RecordWatcher;
use App\Support\Users\TenantUserResolver;
use App\Support\Watchers\WatcherAutoSubscriber;
use App\Support\Watchers\WatcherEligibility;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class WatchersController extends Controller
{
    public function __construct(
        private readonly WatcherAutoSubscriber $watcherAutoSubscriber,
        private readonly SyncRecordWatchersAction $syncRecordWatchers,
        private readonly WatcherEligibility $watcherEligibility,
        private readonly TenantUserResolver $tenantUsers,
    ) {}

    public function index(Request $request, string $record): AnonymousResourceCollection
    {
        $customRecord = $this->authorizeView($request, $record);

        $watchers = RecordWatcher::query()
            ->where('record_id', $customRecord->getKey())
            ->with('user')
            ->get();

        return WatcherResource::collection($watchers);
    }

    public function sync(Request $request, string $record): AnonymousResourceCollection
    {
        $customRecord = $this->authorizeManage($request, $record);

        $this->syncRecordWatchers->execute($customRecord, $request->all());

        $watchers = RecordWatcher::query()
            ->where('record_id', $customRecord->getKey())
            ->with('user')
            ->get();

        return WatcherResource::collection($watchers);
    }

    public function follow(Request $request, string $record): JsonResponse
    {
        $customRecord = $this->authorizeView($request, $record);
        $user = $this->actingUser($request);

        $watcher = $this->watcherAutoSubscriber->subscribe(
            (string) $customRecord->getKey(),
            (string) $user->getKey(),
            WatcherSource::Manual,
        );

        return $this->watcherResponse($request, $watcher);
    }

    public function unfollow(Request $request, string $record): JsonResponse
    {
        $this->authorize('viewAny', CustomRecord::class);

        $user = $this->actingUser($request);
        $customRecord = $this->resolveRecord($record);

        $this->watcherAutoSubscriber->unsubscribe(
            (string) $customRecord->getKey(),
            (string) $user->getKey(),
        );

        return new JsonResponse(status: 204);
    }

    public function addWatcher(Request $request, string $record, string $user): JsonResponse
    {
        $customRecord = $this->authorizeManage($request, $record);
        $actor = $this->actingUser($request);

        $target = $this->tenantUsers->resolve($actor, $user);

        $this->watcherEligibility->assertMayWatch(
            $customRecord,
            [(string) $target->getKey()],
            'user',
            __('i18n.backend.actions.records.sync_record_watchers_action.only_users_of_this_tenant_who_may_view_the'),
        );

        $watcher = $this->watcherAutoSubscriber->subscribe(
            (string) $customRecord->getKey(),
            (string) $target->getKey(),
            WatcherSource::Manual,
            (string) $actor->getKey(),
        );

        return $this->watcherResponse($request, $watcher);
    }

    private function authorizeManage(Request $request, string $record): CustomRecord
    {
        $customRecord = $this->authorizeView($request, $record);
        $ability = "{$customRecord->objectType->slug}.".ObjectTypeAbility::WatchersManage->value;

        if (!$this->actingUser($request)->hasPermission($ability)) {
            throw new AuthorizationException(__('i18n.backend.http.controllers.watchers.watchers_controller.you_may_not_manage_watchers_for_this_record'));
        }

        return $customRecord;
    }

    private function authorizeView(Request $request, string $record): CustomRecord
    {
        $customRecord = $this->resolveRecord($record);

        if ($this->actingUser($request)->cannot('view', $customRecord)) {
            throw new AuthorizationException(__('i18n.backend.http.controllers.watchers.watchers_controller.you_may_not_view_this_record'));
        }

        return $customRecord;
    }

    private function resolveRecord(string $id): CustomRecord
    {
        return CustomRecord::query()
            ->with('objectType')
            ->whereKey($id)
            ->firstOrFail();
    }

    private function watcherResponse(Request $request, RecordWatcher $watcher, int $status = 201): JsonResponse
    {
        return new JsonResponse(
            ['data' => WatcherResource::make($watcher->loadMissing('user'))->resolve($request)],
            $status,
        );
    }
}
