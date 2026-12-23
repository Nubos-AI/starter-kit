<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Retention\RetentionMode;
use App\Scopes\TenantScope;
use App\Traits\ExtraColumns\HasExtraColumns;
use App\Traits\Tenancy\BelongsToTenant;
use Database\Factories\RetentionRuleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string|null $approved_by
 * @property string $category
 * @property bool $is_enabled
 * @property RetentionMode $mode
 * @property int|null $retain_days
 * @property string|null $legal_basis
 * @property Carbon|null $approved_at
 * @property Carbon|null $deleted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[ScopedBy([TenantScope::class])]
#[Fillable(
    [
        'tenant_id',
        'approved_by',
        'category',
        'is_enabled',
        'mode',
        'retain_days',
        'legal_basis',
        'approved_at',
    ]
)]
class RetentionRule extends Model
{
    /** @use HasFactory<RetentionRuleFactory> */
    use HasFactory;
    use BelongsToTenant;
    use HasUlids;
    use SoftDeletes;
    use HasExtraColumns;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'mode' => RetentionMode::class,
            'retain_days' => 'integer',
            'approved_at' => 'datetime',
        ];
    }
}
