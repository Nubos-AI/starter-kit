<?php

declare(strict_types=1);

namespace App\Http\Middleware\Api;

use App\Enums\Api\ApiAccessLevel;
use App\Enums\Api\ApiTokenAbility;
use App\Models\Goal;
use App\Models\ObjectType;
use App\Models\Report;
use App\Models\User;
use App\Support\Api\ApiAbilityMap;
use App\Support\Api\ReportTokenScope;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Laravel\Sanctum\Exceptions\MissingAbilityException;
use Laravel\Sanctum\PersonalAccessToken;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

class EnsureReportAbility
{
    public function __construct(
        private readonly ApiAbilityMap $abilityMap,
        private readonly ReportTokenScope $tokenScope,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->user()?->currentAccessToken();
        $user = $request->user();

        if (!$token instanceof PersonalAccessToken || !$user instanceof User) {
            throw new AuthenticationException;
        }

        $report = $this->reportFor($user, $request);

        if (!$this->tokenScope->mayRead($token, $report)) {
            throw new MissingAbilityException([
                ApiTokenAbility::forLevel(ApiAccessLevel::Read)->value,
                $this->abilityMap->abilityFor((string) $report->objectType?->slug, ApiAccessLevel::Read),
            ]);
        }

        return $next($request);
    }

    private function reportFor(User $user, Request $request): Report
    {
        $reportId = $request->route('report');

        if (is_string($reportId)) {
            $report = Report::query()
                ->with('objectType')
                ->where('tenant_id', $user->tenant_id)
                ->whereKey($reportId)
                ->first();

            return $this->typedReport($report, Report::class, $reportId);
        }

        $goalId = $request->route('goal');

        if (is_string($goalId)) {
            $goal = Goal::query()
                ->with('report.objectType')
                ->where('tenant_id', $user->tenant_id)
                ->whereKey($goalId)
                ->first();

            return $this->typedReport($goal?->report, Goal::class, $goalId);
        }

        throw new LogicException(__('i18n.backend.http.middleware.api.ensure_report_ability.ensure_report_ability_requires_a_report_or_goal_route'));
    }

    /**
     * @param  class-string<Model>  $model
     */
    private function typedReport(?Report $report, string $model, string $identifier): Report
    {
        if (!$report instanceof Report || !$report->objectType instanceof ObjectType) {
            throw (new ModelNotFoundException)->setModel($model, [$identifier]);
        }

        return $report;
    }
}
