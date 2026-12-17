<script setup lang="ts">
import type { FormDataType } from '@inertiajs/core';
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AnchorApprovalDefinitionsController from '@/actions/App/Http/Controllers/Approvals/AnchorApprovalDefinitionsController';
import type {
  ApprovalAnchorKey,
  ApprovalDefinitionFormValue,
  ApprovalDefinitionRow,
  ApprovalStageRow,
  ApprovalStageValue,
} from '@/domains/workflow/data';
import { ApprovalDefinitionCard } from '@/domains/workflow/ui-approvals';
import { useI18n } from '@/shared/composables/useI18n';
import { useUnsavedChanges } from '@/shared/composables/useUnsavedChanges';
import { useExtraColumns } from '@/shared/extra-columns/composables/useExtraColumns';
import type { ExtraColumnValues } from '@/shared/extra-columns/types/extraColumns';
import ExtraColumnFields from '@/shared/extra-columns/ui/ExtraColumnFields.vue';
import type { SelectOption } from '@/shared/types/ui';
import FormActions from '@/shared/ui/FormActions.vue';
import PageShell from '@/shared/ui/PageShell.vue';
import UnsavedChangesDialog from '@/shared/ui/UnsavedChangesDialog.vue';

const { t } = useI18n();

const PAGE_TITLE = t('i18n.pages.approvals.definitions.approval_rules');

const PAGE_DESCRIPTION = t('i18n.pages.approvals.definitions.choose_who_must_approve_a_promotion_before_it_runs');

const ANCHOR_KINDS: ApprovalAnchorKey[] = ['promotion'];

interface AnchorDefinitionPayload {
  is_active: boolean;
  stages: ApprovalStageValue[];
}

const props = defineProps<{
  definitions: Record<ApprovalAnchorKey, ApprovalDefinitionRow | null>;
  warnings: Record<ApprovalAnchorKey, string[]>;
  roleOptions: SelectOption[];
  teamOptions: SelectOption[];
  userOptions: SelectOption[];
}>();

const extraColumns = useExtraColumns('approval_definitions');

const values = ref<Record<ApprovalAnchorKey, ApprovalDefinitionFormValue>>({
  promotion: seed('promotion'),
});

const extraValues = ref<Record<ApprovalAnchorKey, ExtraColumnValues>>({
  promotion: extraColumns.initialValues(props.definitions.promotion?.extraColumns),
});

const baselines = ref<Record<ApprovalAnchorKey, string>>({
  promotion: serialize('promotion'),
});

const errors = ref<Record<ApprovalAnchorKey, Record<string, string>>>({
  promotion: {},
});

const processing = ref<boolean>(false);

const backHref = computed<string>(() => AnchorApprovalDefinitionsController.index.url());

const changedKinds = computed<ApprovalAnchorKey[]>(() =>
  ANCHOR_KINDS.filter((kind) => serialize(kind) !== baselines.value[kind]),
);

const { promptOpen, requestLeave, confirmLeave, cancelLeave, markSaved } = useUnsavedChanges({
  values: () => [values.value, extraValues.value],
  backHref: () => backHref.value,
});

function serialize(kind: ApprovalAnchorKey): string {
  return JSON.stringify([values.value[kind], extraValues.value[kind]]);
}

function seed(kind: ApprovalAnchorKey): ApprovalDefinitionFormValue {
  const stored = props.definitions[kind];

  if (stored === null) {
    return {
      is_active: false,
      rejection_stage_transition_id: null,
      exclusions: {
        trigger: true,
        last_editor: true,
        creator: true,
        owner: true,
      },
      stages: [],
    };
  }

  return {
    is_active: stored.is_active,
    rejection_stage_transition_id: null,
    exclusions: { ...stored.exclusions },
    stages: stored.stages.map((stage: ApprovalStageRow): ApprovalStageValue => ({
      quorum_type: stage.quorum_type,
      quorum_count: stage.quorum_count,
      deadline_hours: stage.deadline_hours,
      escalation_type: stage.escalation_type,
      escalation_sources: stage.escalation_sources,
      candidate_sources: stage.candidate_sources,
    })),
  };
}

function onCardUpdate(kind: ApprovalAnchorKey, value: ApprovalDefinitionFormValue): void {
  values.value = { ...values.value, [kind]: value };
}

function isChanged(kind: ApprovalAnchorKey): boolean {
  return changedKinds.value.includes(kind);
}

function onSave(kind: ApprovalAnchorKey): void {
  if (!isChanged(kind)) {
    return;
  }

  processing.value = true;
  submit(kind);
}

function payloadOf(kind: ApprovalAnchorKey): AnchorDefinitionPayload {
  const value = values.value[kind];

  return {
    is_active: value.is_active,
    stages: value.stages,
    ...extraColumns.payloadOf(extraValues.value[kind]),
  };
}

function submit(kind: ApprovalAnchorKey): void {
  router.put<FormDataType<AnchorDefinitionPayload>>(
    AnchorApprovalDefinitionsController.update.url({ kind }),
    payloadOf(kind),
    {
      onError: (received: Record<string, string>): void => {
        errors.value = { ...errors.value, [kind]: received };
        processing.value = false;
      },
      onSuccess: (): void => {
        errors.value = { ...errors.value, [kind]: {} };
        baselines.value = {
          ...baselines.value,
          [kind]: serialize(kind),
        };
        processing.value = false;

        if (changedKinds.value.length === 0) {
          markSaved();
        }
      },
    },
  );
}
</script>

<template>
  <PageShell :title="PAGE_TITLE" :description="PAGE_DESCRIPTION">
    <ApprovalDefinitionCard
      v-for="kind in ANCHOR_KINDS"
      :key="kind"
      :model-value="values[kind]"
      :warnings="props.warnings[kind]"
      :role-options="props.roleOptions"
      :team-options="props.teamOptions"
      :user-options="props.userOptions"
      :anchor-kind="kind"
      :existing="props.definitions[kind] !== null"
      :errors="errors[kind]"
      @update:model-value="(value: ApprovalDefinitionFormValue) => onCardUpdate(kind, value)"
    >
      <ExtraColumnFields
        :model-value="extraValues[kind]"
        :definitions="extraColumns.form.value"
        :errors="errors[kind]"
        :disabled="processing"
        @update:model-value="(value: ExtraColumnValues) => (extraValues = { ...extraValues, [kind]: value })"
      />
      <FormActions
        type="button"
        :dirty="isChanged(kind)"
        :processing="processing"
        :data-approval-save-row="kind"
        @cancel="requestLeave"
        @save="onSave(kind)"
      />
    </ApprovalDefinitionCard>

    <UnsavedChangesDialog :open="promptOpen" @confirm="confirmLeave" @cancel="cancelLeave" />
  </PageShell>
</template>
