<?php

declare(strict_types=1);

namespace App\Support\Segments;

use App\Models\Segment;
use App\Models\User;

class ManageableSegmentResolver
{
    public function resolve(User $actor, string $segmentId): Segment
    {
        return Segment::query()
            ->where('tenant_id', $actor->tenant_id)
            ->whereKey($segmentId)
            ->firstOrFail();
    }
}
