<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import RetentionRulesController from '@/actions/App/Http/Controllers/Retention/RetentionRulesController';
import { useI18n } from '@/shared/composables/useI18n';
import { formatDateTime } from '@/shared/lib/formatDate';
import { RETENTION_RULE } from '@/shared/lib/statusMaps';
import ConfirmDialog from '@/shared/ui/ConfirmDialog.vue';
import FormField from '@/shared/ui/FormField.vue';
import FormSwitch from '@/shared/ui/FormSwitch.vue';
import { Button } from '@/shared/ui/primitives/button';
import { Combobox } from '@/shared/ui/primitives/combobox';
import { Input } from '@/shared/ui/primitives/input';
import { StatusBadge } from '@/shared/ui/primitives/status-badge';
import { Textarea } from '@/shared/ui/primitives/textarea';
import TitledCard from '@/shared/ui/TitledCard.vue';
import type { RetentionCategoryRow } from '../types';

const { scoped } = useI18n();
const label = scoped('i18n.pages.organisation.retention');

const props = defineProps<{
  category: RetentionCategoryRow;
  canUpdate: boolean;
}>();

const isConfirming = ref<boolean>(false);

const form = useForm({
  category: props.category.key,
  mode: props.category.mode,
  retain_days: props.category.retainDays === null ? '' : String(props.category.retainDays),
  legal_basis: props.category.legalBasis ?? '',
  is_enabled: props.category.isEnabled,
});

const approval = useForm({});

const modeOptions = computed(() =>
  props.category.modes.map((mode) => ({ value: mode, label: label(`modes.${mode}`) })),
);

const status = computed<string>(() => {
  if (props.category.isActive) {
    return 'active';
  }

  if (props.category.ruleId !== null && props.category.approvedAt === null) {
    return 'pending';
  }

  return 'inactive';
});

const canApprove = computed<boolean>(
  () => props.canUpdate && !form.isDirty && props.category.ruleId !== null && props.category.approvedAt === null,
);

function save(): void {
  form.put(RetentionRulesController.update.url(), { preserveScroll: true });
}

function approve(): void {
  if (props.category.ruleId === null) {
    return;
  }

  approval.post(RetentionRulesController.approve.url({ retentionRule: props.category.ruleId }), {
    preserveScroll: true,
    onFinish: () => {
      isConfirming.value = false;
    },
  });
}
</script>

<template>
  <TitledCard :title="category.key" :data-retention-category="category.key">
    <template #actions>
      <StatusBadge :map="RETENTION_RULE" :status="status" data-retention-status />
    </template>

    <div class="grid gap-4 sm:grid-cols-2">
      <FormField :label="label('mode')" :for="`retention-mode-${category.key}`" :error="form.errors.mode" required>
        <Combobox
          :id="`retention-mode-${category.key}`"
          :model-value="form.mode"
          :options="modeOptions"
          :disabled="!canUpdate"
          @update:model-value="form.mode = $event ?? ''"
        />
      </FormField>
      <FormField
        :label="label('retain_days')"
        :for="`retention-days-${category.key}`"
        :error="form.errors.retain_days"
        required
      >
        <Input
          :id="`retention-days-${category.key}`"
          v-model="form.retain_days"
          type="number"
          min="1"
          step="1"
          :disabled="!canUpdate"
        />
      </FormField>
    </div>
    <FormField
      :label="label('legal_basis')"
      :for="`retention-basis-${category.key}`"
      :error="form.errors.legal_basis"
      required
    >
      <Textarea :id="`retention-basis-${category.key}`" v-model="form.legal_basis" rows="2" :disabled="!canUpdate" />
    </FormField>
    <FormSwitch
      :id="`retention-enabled-${category.key}`"
      v-model="form.is_enabled"
      :label="label('is_enabled')"
      :disabled="!canUpdate"
    />

    <div class="flex flex-wrap items-center justify-end gap-3">
      <span v-if="category.approvedAt !== null" class="mr-auto text-sm text-muted-foreground" data-retention-approved>
        {{ label('approved_at', { date: formatDateTime(category.approvedAt) }) }}
      </span>
      <Button
        v-if="canApprove"
        variant="outline"
        :disabled="approval.processing"
        data-retention-approve
        @click="isConfirming = true"
      >
        {{ label('approve') }}
      </Button>
      <Button v-if="canUpdate" :disabled="!form.isDirty || form.processing" data-retention-save @click="save">
        {{ label('save') }}
      </Button>
    </div>

    <ConfirmDialog
      v-model:open="isConfirming"
      :title="label('approve_title')"
      :description="label('approve_description', { category: category.key, days: String(category.retainDays ?? '') })"
      :confirm-label="label('approve')"
      variant="destructive"
      :pending="approval.processing"
      @confirm="approve"
    />
  </TitledCard>
</template>
