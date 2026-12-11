<script setup lang="ts">
import { resolveBasicFieldWidget } from '@/shared/fields/utils/basicFieldWidgets';
import FormField from '@/shared/ui/FormField.vue';
import type { ExtraColumnDefinition, ExtraColumnValues } from '../types/extraColumns';

const props = withDefaults(
  defineProps<{
    definitions: ExtraColumnDefinition[];
    errors?: Partial<Record<string, string>>;
    disabled?: boolean;
    idPrefix?: string;
  }>(),
  { errors: () => ({}), disabled: false, idPrefix: 'extra-column' },
);

const values = defineModel<ExtraColumnValues>({ required: true });

function fieldOf(definition: ExtraColumnDefinition): ExtraColumnDefinition {
  return { ...definition, key: `${props.idPrefix}-${definition.key}` };
}

function errorOf(key: string): string | undefined {
  return props.errors[`extra_columns.${key}`];
}

function inputTypeOf(definition: ExtraColumnDefinition): Record<string, string> {
  const inputType = resolveBasicFieldWidget(definition.field_type)?.inputType;

  return inputType === undefined ? {} : { inputType };
}

function update(key: string, value: unknown): void {
  values.value = { ...values.value, [key]: value };
}
</script>

<template>
  <div v-if="definitions.length > 0" class="grid gap-4 sm:grid-cols-2" data-extra-column-fields>
    <FormField
      v-for="definition in definitions"
      :key="definition.key"
      v-slot="{ describedBy }"
      :for="`${idPrefix}-${definition.key}`"
      :label="definition.label"
      :required="definition.is_required"
      :help="definition.description"
      :error="errorOf(definition.key)"
      :data-extra-column="definition.key"
    >
      <component
        :is="resolveBasicFieldWidget(definition.field_type)?.component"
        :model-value="values[definition.key]"
        :field="fieldOf(definition)"
        v-bind="inputTypeOf(definition)"
        :error="errorOf(definition.key)"
        :described-by="describedBy"
        :disabled="disabled"
        @update:model-value="update(definition.key, $event)"
      />
    </FormField>
  </div>
</template>
