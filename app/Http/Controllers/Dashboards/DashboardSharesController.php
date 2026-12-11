<?php

declare(strict_types=1);

namespace App\Http\Controllers\Dashboards;

use App\Actions\Dashboards\RevokeDashboardShareAction;
use App\Actions\Dashboards\ShareDashboardAction;
use App\Http\Controllers\Abstracts\Controller;
use App\Http\Resources\Dashboards\DashboardShareResource;
use App\Models\Dashboard;
use App\Models\DashboardShare;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardSharesController extends Controller
{
    public function __construct(
        private readonly ShareDashboardAction $shareDashboard,
        private readonly RevokeDashboardShareAction $revokeShare,
    ) {}

    public function index(Request $request, string $dashboard): JsonResponse
    {
        $this->authorize('share', $model = $this->resolveDashboard($this->actingUser($request), $dashboard));

        $shares = DashboardShare::query()
            ->where('dashboard_id', $model->getKey())
            ->with('grantee')
            ->get();

        return new JsonResponse([
            'data' => DashboardShareResource::collection($shares)->resolve($request),
        ]);
    }

    public function store(Request $request, string $dashboard): JsonResponse
    {
        $this->authorize('share', $model = $this->resolveDashboard($this->actingUser($request), $dashboard));

        $user = $this->actingUser($request);

        $share = $this->shareDashboard->execute($model, $request->all(), $user);

        return new JsonResponse([
            'data' => (new DashboardShareResource($share))->resolve($request),
        ], 201);
    }

    public function destroy(Request $request, string $dashboard, string $share): JsonResponse
    {
        $this->authorize('share', $model = $this->resolveDashboard($this->actingUser($request), $dashboard));

        $user = $this->actingUser($request);

        $shareModel = DashboardShare::query()->whereKey($share)->firstOrFail();

        if ($shareModel->dashboard_id !== $model->getKey()) {
            throw (new ModelNotFoundException)->setModel(DashboardShare::class);
        }

        $this->revokeShare->execute($user, $shareModel);

        return new JsonResponse(null, 204);
    }

    private function resolveDashboard(User $user, string $dashboard): Dashboard
    {
        return Dashboard::query()
            ->where('tenant_id', $user->tenant_id)
            ->with('shares')
            ->whereKey($dashboard)
            ->firstOrFail();
    }
}
