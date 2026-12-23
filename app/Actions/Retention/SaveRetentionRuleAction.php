<?php

declare(strict_types=1);

namespace App\Actions\Retention;

use App\Contracts\Retention\RetentionCategoryInterface;
use App\Enums\Retention\RetentionMode;
use App\Models\RetentionRule;
use App\Models\User;
use App\Support\Retention\RetentionCategories;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class SaveRetentionRuleAction
{
    protected int $maxRetainDays = 36500;

    protected int $legalBasisLength = 1000;

    public function __construct(protected readonly RetentionCategories $categories) {}

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     * @throws Throwable
     */
    public function execute(User $actor, array $input): RetentionRule
    {
        $category = $this->categoryOf($input['category'] ?? null);

        $validated = Validator::make($input, [
            'category' => ['required', 'string', Rule::in($category instanceof RetentionCategoryInterface ? [$category->key()] : [])],
            'mode' => ['required', 'string', Rule::in(array_map(static fn (RetentionMode $mode): string => $mode->value, $category?->modes() ?? []))],
            'retain_days' => ['required', 'integer', 'min:1', "max:{$this->maxRetainDays}"],
            'legal_basis' => ['required', 'string', "max:{$this->legalBasisLength}"],
            'is_enabled' => ['required', 'boolean'],
        ], [], [
            'category' => __('i18n.backend.actions.retention.attributes.category'),
            'mode' => __('i18n.backend.actions.retention.attributes.mode'),
            'retain_days' => __('i18n.backend.actions.retention.attributes.retain_days'),
            'legal_basis' => __('i18n.backend.actions.retention.attributes.legal_basis'),
            'is_enabled' => __('i18n.backend.actions.retention.attributes.is_enabled'),
        ])->validate();

        $rule = DB::transaction(static fn (): RetentionRule => RetentionRule::query()->updateOrCreate(
            ['category' => $validated['category']],
            [
                'approved_by' => null,
                'is_enabled' => (bool) $validated['is_enabled'],
                'mode' => $validated['mode'],
                'retain_days' => (int) $validated['retain_days'],
                'legal_basis' => trim((string) $validated['legal_basis']),
                'approved_at' => null,
            ],
        ));

        Log::info('Retention rule saved and awaiting approval.', ['tenant_id' => $rule->tenant_id, 'category' => $rule->category, 'actor_id' => $actor->getKey()]);

        return $rule;
    }

    protected function categoryOf(mixed $key): ?RetentionCategoryInterface
    {
        return is_string($key) ? $this->categories->select([$key])[0] ?? null : null;
    }
}
