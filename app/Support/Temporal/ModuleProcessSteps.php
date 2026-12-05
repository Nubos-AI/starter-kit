<?php

declare(strict_types=1);

namespace App\Support\Temporal;

use App\Models\Tenant;
use App\Support\Modules\ModuleExecutionGate;
use App\Support\Tenancy\TenantBinder;
use Throwable;

class ModuleProcessSteps
{
    public function __construct(
        private readonly ProcessStepRunner $steps,
        private readonly ModuleExecutionGate $execution,
        private readonly TenantBinder $tenants,
    ) {}

    /**
     * @template TResult
     *
     * @param  array<string, scalar|null>  $context
     * @param  callable(Tenant): TResult  $work
     * @return TResult
     *
     * @throws Throwable
     */
    public function inTenant(string $module, string $step, string $tenantId, array $context, callable $work): mixed
    {
        return $this->steps->run(
            $step,
            ['tenant_id' => $tenantId, ...$context],
            fn (): mixed => $this->execution->run($module, fn (): mixed => $this->tenants->run($tenantId, $work)),
        );
    }

    /**
     * @template TResult
     *
     * @param  array<string, scalar|null>  $context
     * @param  callable(): TResult  $work
     * @return TResult
     *
     * @throws Throwable
     */
    public function global(string $module, string $step, array $context, callable $work): mixed
    {
        return $this->steps->run(
            $step,
            $context,
            fn (): mixed => $this->execution->run($module, fn (): mixed => $work()),
        );
    }
}
