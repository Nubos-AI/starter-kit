<?php

declare(strict_types=1);

namespace App\Http\Controllers\Dashboards;

use App\Actions\Dashboards\AddDashboardWidgetAction;
use App\Actions\Dashboards\RemoveDashboardWidgetAction;
use App\Actions\Dashboards\UpdateDashboardLayoutAction;
use App\Actions\Dashboards\UpdateDashboardWidgetAction;
use App\Http\Controllers\Abstracts\Controller;
use App\Http\Resources\Dashboards\DashboardWidgetResource;
use App\Support\Dashboards\DashboardWidgetLocator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardWidgetsController extends Controller
{
    public function __construct(
        private readonly AddDashboardWidgetAction $addWidget,
        private readonly UpdateDashboardWidgetAction $updateWidget,
        private readonly RemoveDashboardWidgetAction $removeWidget,
        private readonly UpdateDashboardLayoutAction $updateLayout,
        private readonly DashboardWidgetLocator $locator,
    ) {}

    public function store(Request $request, string $dashboard): JsonResponse
    {
        $this->authorize('update', $model = $this->locator->resolveDashboard($this->actingUser($request), $dashboard));

        $user = $this->actingUser($request);

        $widget = $this->addWidget->execute($user, $model, $request->all());

        return new JsonResponse([
            'data' => (new DashboardWidgetResource($widget))->resolve($request),
        ], 201);
    }

    public function update(Request $request, string $dashboard, string $widget): JsonResponse
    {
        $this->authorize('update', $model = $this->locator->resolveWidget($this->actingUser($request), $dashboard, $widget));

        $user = $this->actingUser($request);

        $updated = $this->updateWidget->execute($user, $model, $request->all());

        return new JsonResponse([
            'data' => (new DashboardWidgetResource($updated))->resolve($request),
        ]);
    }

    public function destroy(Request $request, string $dashboard, string $widget): JsonResponse
    {
        $this->authorize('delete', $model = $this->locator->resolveWidget($this->actingUser($request), $dashboard, $widget));

        $user = $this->actingUser($request);

        $this->removeWidget->execute($user, $model);

        return new JsonResponse(null, 204);
    }

    public function updateLayout(Request $request, string $dashboard): JsonResponse
    {
        $this->authorize('update', $model = $this->locator->resolveDashboard($this->actingUser($request), $dashboard));

        $user = $this->actingUser($request);

        $this->updateLayout->execute($user, $model, $request->all());

        return new JsonResponse(['data' => ['id' => (string) $model->getKey()]]);
    }
}
