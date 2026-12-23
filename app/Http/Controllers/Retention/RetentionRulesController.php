<?php

declare(strict_types=1);

namespace App\Http\Controllers\Retention;

use App\Actions\Retention\ApproveRetentionRuleAction;
use App\Actions\Retention\SaveRetentionRuleAction;
use App\Contracts\Retention\RetentionCategoryInterface;
use App\Enums\Retention\RetentionMode;
use App\Http\Controllers\Abstracts\Controller;
use App\Models\RetentionRule;
use App\Models\TenantSetting;
use App\Support\Retention\RetentionCategories;
use App\Support\Retention\RetentionRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class RetentionRulesController extends Controller
{
    public function __construct(
        private readonly RetentionCategories $categories,
        private readonly RetentionRules $rules,
    ) {}

    public function edit(Request $request): Response
    {
        $this->authorize('view', TenantSetting::class);

        $stored = RetentionRule::query()->get()->keyBy('category');

        return Inertia::render('organisation/RetentionRules', [
            'categories' => array_map(fn (RetentionCategoryInterface $category): array => $this->rowOf($category, $stored->get($category->key())), $this->categories->select()),
            'canUpdate' => $this->actingUser($request)->can('update', TenantSetting::class),
        ]);
    }

    /**
     * @throws ValidationException
     * @throws Throwable
     */
    public function update(Request $request, SaveRetentionRuleAction $action): RedirectResponse
    {
        $this->authorize('update', TenantSetting::class);

        $action->execute($this->actingUser($request), $request->only(['category', 'mode', 'retain_days', 'legal_basis', 'is_enabled']));

        return back();
    }

    public function approve(Request $request, RetentionRule $retentionRule, ApproveRetentionRuleAction $action): RedirectResponse
    {
        $this->authorize('update', TenantSetting::class);

        $action->execute($this->actingUser($request), $retentionRule);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function rowOf(RetentionCategoryInterface $category, ?RetentionRule $rule): array
    {
        $effective = $this->rules->for($category->key());

        return [
            'key' => $category->key(),
            'modes' => array_map(static fn (RetentionMode $mode): string => $mode->value, $category->modes()),
            'ruleId' => $rule === null ? null : (string) $rule->getKey(),
            'mode' => in_array($effective->mode, $category->modes(), true) ? $effective->mode->value : ($category->modes()[0] ?? $effective->mode)->value,
            'retainDays' => $effective->retainDays,
            'legalBasis' => $rule?->legal_basis,
            'isEnabled' => $rule === null ? $effective->isEnabled : $rule->is_enabled,
            'approvedAt' => $rule?->approved_at?->toISOString(),
            'isActive' => $effective->isEnabled,
        ];
    }
}
