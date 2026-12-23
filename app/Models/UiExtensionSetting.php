<?php

declare(strict_types=1);

namespace App\Models;

use App\Policies\Modules\UiExtensionSettingPolicy;
use App\Scopes\TenantScope;
use App\Traits\ExtraColumns\HasExtraColumns;
use App\Traits\Tenancy\BelongsToTenant;
use Database\Factories\UiExtensionSettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $extension_id
 * @property bool $is_enabled
 * @property int|null $position
 * @property list<string>|null $role_ids
 * @property Carbon|null $deleted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[ScopedBy([TenantScope::class])]
#[UsePolicy(UiExtensionSettingPolicy::class)]
#[Fillable(
    [
        'tenant_id',
        'extension_id',
        'is_enabled',
        'position',
        'role_ids',
    ]
)]
class UiExtensionSetting extends Model
{
    /** @use HasFactory<UiExtensionSettingFactory> */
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
            'position' => 'integer',
            'role_ids' => 'array',
        ];
    }
}
