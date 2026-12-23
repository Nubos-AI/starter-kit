<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Retention\RetentionMode;
use App\Scopes\TenantScope;
use App\Traits\ExtraColumns\HasExtraColumns;
use App\Traits\Tenancy\BelongsToTenant;
use Database\Factories\RetentionRunFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $category
 * @property bool $is_dry_run
 * @property RetentionMode $mode
 * @property int $matched_count
 * @property int $held_count
 * @property int $processed_count
 * @property int $failed_count
 * @property Carbon $cutoff_at
 * @property Carbon $started_at
 * @property Carbon $finished_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[ScopedBy([TenantScope::class])]
#[Fillable(
    [
        'tenant_id',
        'category',
        'is_dry_run',
        'mode',
        'matched_count',
        'held_count',
        'processed_count',
        'failed_count',
        'cutoff_at',
        'started_at',
        'finished_at',
    ]
)]
class RetentionRun extends Model
{
    /** @use HasFactory<RetentionRunFactory> */
    use HasFactory;
    use BelongsToTenant;
    use HasUlids;
    use HasExtraColumns;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_dry_run' => 'boolean',
            'mode' => RetentionMode::class,
            'matched_count' => 'integer',
            'held_count' => 'integer',
            'processed_count' => 'integer',
            'failed_count' => 'integer',
            'cutoff_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
