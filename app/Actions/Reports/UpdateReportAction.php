<?php

declare(strict_types=1);

namespace App\Actions\Reports;

use App\Enums\Reports\ReportExecutionMode;
use App\Exceptions\Reports\ReportNotExecutableException;
use App\Models\ObjectType;
use App\Models\Report;
use App\Models\User;
use App\Support\Audit\AdminArtifactAuditor;
use App\Support\ExtraColumns\ExtraColumnInput;
use App\Support\Reports\ReportDefinitionValidator;
use App\Support\Reports\ReportIndexRequester;
use App\Support\Reports\ReportInputRules;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

class UpdateReportAction
{
    public function __construct(
        private readonly ReportDefinitionValidator $definitionValidator,
        private readonly AdminArtifactAuditor $auditor,
        private readonly ReportIndexRequester $indexRequester,
        private readonly ExtraColumnInput $extraColumns,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws AuthorizationException
     * @throws ValidationException
     * @throws Throwable
     */
    public function execute(User $actor, Report $report, array $input): Report
    {
        Gate::forUser($actor)->authorize('update', $report);

        $table = $report->getTable();
        $validated = Validator::make(
            $input,
            [...ReportInputRules::rules(false), ...$this->extraColumns->rules($table)],
            [],
            $this->extraColumns->attributes($table),
        )->validate();
        $extraValues = $this->extraColumns->values($table, $validated);

        $previousMode = $report->execution_mode;

        $mode = is_string($validated['execution_mode'] ?? null)
            ? ReportExecutionMode::from($validated['execution_mode'])
            : $previousMode;

        if ($mode !== $previousMode && $mode === ReportExecutionMode::Definer && !$actor->isEscalatedAuthority()) {
            throw ValidationException::withMessages([
                'execution_mode' => __('i18n.backend.actions.reports.update_report_action.only_an_elevated_role_may_switch_a_report_to'),
            ]);
        }

        $objectType = ObjectType::query()->whereKey($report->object_type_id)->firstOrFail();

        try {
            $definition = $this->definitionValidator->validate($validated, $objectType, $actor);
        } catch (ReportNotExecutableException $exception) {
            throw ReportInputRules::toValidationException($exception, $validated);
        }

        $saved = DB::transaction(function () use ($report, $validated, $mode, $previousMode, $definition, $extraValues): Report {
            $report->fill([...ReportInputRules::attributes($validated, $mode), ...$extraValues]);

            $report->save();

            if ($mode !== $previousMode) {
                $this->auditor->record(
                    $report,
                    ['execution_mode' => $previousMode->value],
                    ['execution_mode' => $mode->value],
                );
            }

            $this->indexRequester->request($definition, $report);

            return $report;
        });

        return $saved;
    }
}
