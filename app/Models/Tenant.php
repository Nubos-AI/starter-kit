<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\ExtraColumns\HasExtraColumns;
use App\Traits\Modules\HasModuleAttributes;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $name
 * @property string $slug
 * @property string|null $domain
 * @property Carbon|null $domain_verified_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['name', 'slug', 'domain', 'domain_verified_at'])]
class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory;
    use HasUlids;
    use HasModuleAttributes;
    use SoftDeletes;
    use HasExtraColumns;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'domain_verified_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<Tenant>  $query
     */
    #[Scope]
    protected function verifiedDomain(Builder $query, string $domain): void
    {
        $query->where('domain', $domain)->whereNotNull('domain_verified_at');
    }
}
