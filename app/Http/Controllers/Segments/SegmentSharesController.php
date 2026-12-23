<?php

declare(strict_types=1);

namespace App\Http\Controllers\Segments;

use App\Actions\Segments\RevokeSegmentShareAction;
use App\Actions\Segments\ShareSegmentAction;
use App\Http\Controllers\Abstracts\Controller;
use App\Models\SegmentShare;
use App\Support\Segments\ManageableSegmentResolver;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SegmentSharesController extends Controller
{
    public function __construct(
        private readonly ShareSegmentAction $shareSegment,
        private readonly RevokeSegmentShareAction $revokeShare,
        private readonly ManageableSegmentResolver $manageableSegments,
    ) {}

    public function index(Request $request, string $segment): JsonResponse
    {
        $this->authorize('share', $model = $this->manageableSegments->resolve($this->actingUser($request), $segment));

        $shares = SegmentShare::query()
            ->where('segment_id', $model->getKey())
            ->get()
            ->map(fn (SegmentShare $share): array => $this->present($share))
            ->all();

        return new JsonResponse(['data' => $shares]);
    }

    public function store(Request $request, string $segment): JsonResponse
    {
        $this->authorize('share', $model = $this->manageableSegments->resolve($this->actingUser($request), $segment));

        $user = $this->actingUser($request);

        $share = $this->shareSegment->execute($model, $request->all(), $user);

        return new JsonResponse(['data' => $this->present($share)], 201);
    }

    public function destroy(Request $request, string $segment, string $share): JsonResponse
    {
        $this->authorize('share', $model = $this->manageableSegments->resolve($this->actingUser($request), $segment));

        $user = $this->actingUser($request);

        $shareModel = SegmentShare::query()->whereKey($share)->firstOrFail();

        if ($shareModel->segment_id !== $model->getKey()) {
            throw (new ModelNotFoundException)->setModel(SegmentShare::class);
        }

        $this->revokeShare->execute($user, $shareModel);

        return new JsonResponse(null, 204);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(SegmentShare $share): array
    {
        return [
            'id' => (string) $share->getKey(),
            'grantee_type' => $share->grantee_type,
            'grantee_id' => $share->grantee_id,
            'can_edit' => $share->can_edit,
        ];
    }
}
