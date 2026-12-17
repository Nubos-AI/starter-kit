<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useI18n } from '@/shared/composables/useI18n';
import FormActions from '@/shared/ui/FormActions.vue';
import TitledCard from '@/shared/ui/TitledCard.vue';
import type { ExtraColumnDefinition, ExtraColumnPayload, ExtraColumnValues } from '../types/extraColumns';
import ExtraColumnFields from './ExtraColumnFields.vue';

const props = defineProps<{
  definitions: ExtraColumnDefinition[];
  values: ExtraColumnValues | null | undefined;
  url: string;
}>();

const { scoped } = useI18n();
const label = scoped('i18n.components.extra_columns.locked_card');

function initial(): ExtraColumnValues {
  return Object.fromEntries(
    props.definitions.map((definition) => [definition.key, props.values?.[definition.key] ?? null]),
  );
}

const saved = ref<ExtraColumnValues>(initial());
const current = ref<ExtraColumnValues>(initial());
const form = useForm<ExtraColumnPayload>({});

const isDirty = computed<boolean>(() => JSON.stringify(current.value) !== JSON.stringify(saved.value));

function cancel(): void {
  current.value = { ...saved.value };
  form.clearErrors();
}

function save(): void {
  form
    .transform(() => ({ extra_columns: current.value }))
    .put(props.url, {
      preserveScroll: true,
      onSuccess: () => {
        saved.value = { ...current.value };
      },
    });
}
</script>

<template>
  <TitledCard
    v-if="definitions.length > 0"
    :title="label('title')"
    :description="label('description')"
    data-locked-extra-columns
  >
    <ExtraColumnFields v-model="current" :definitions="definitions" :errors="form.errors" />
    <FormActions
      v-if="isDirty"
      type="button"
      :dirty="isDirty"
      :processing="form.processing"
      @cancel="cancel"
      @save="save"
    />
  </TitledCard>
</template>
