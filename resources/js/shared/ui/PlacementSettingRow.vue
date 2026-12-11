<script setup lang="ts">
import { computed } from 'vue';
import type { SelectOption } from '@/shared/types/ui';
import FormField from '@/shared/ui/FormField.vue';
import FormSwitch from '@/shared/ui/FormSwitch.vue';
import { MultiSelect } from '@/shared/ui/primitives/multi-select';
import { NumberInput } from '@/shared/ui/primitives/number-input';

const props = withDefaults(
  defineProps<{
    idPrefix: string;
    label: string;
    description?: string;
    positionLabel: string;
    positionHint?: string;
    audienceLabel?: string;
    audienceHint?: string;
    audiencePlaceholder?: string;
    audienceOptions?: SelectOption[];
    enabledError?: string;
    positionError?: string;
    audienceError?: string;
    disabled?: boolean;
  }>(),
  {
    description: undefined,
    positionHint: undefined,
    audienceLabel: undefined,
    audienceHint: undefined,
    audiencePlaceholder: undefined,
    audienceOptions: undefined,
    enabledError: undefined,
    positionError: undefined,
    audienceError: undefined,
    disabled: false,
  },
);

const isEnabled = defineModel<boolean>('isEnabled', { required: true });
const position = defineModel<string>('position', { required: true });
const audience = defineModel<string[]>('audience', { default: () => [] });

const hasAudience = computed<boolean>(() => props.audienceOptions !== undefined);
</script>

<template>
  <div class="grid gap-4" :class="hasAudience ? 'sm:grid-cols-3' : 'sm:grid-cols-2'">
    <FormSwitch
      :id="`${idPrefix}-enabled`"
      v-model="isEnabled"
      :label="label"
      :description="description"
      :error="enabledError"
      :disabled="disabled"
    />

    <FormField :label="positionLabel" :for="`${idPrefix}-position`" :hint="positionHint" :error="positionError">
      <NumberInput :id="`${idPrefix}-position`" v-model="position" :disabled="disabled" />
    </FormField>

    <FormField
      v-if="audienceOptions !== undefined"
      :label="audienceLabel"
      :for="`${idPrefix}-audience`"
      :hint="audienceHint"
      :error="audienceError"
    >
      <MultiSelect
        :id="`${idPrefix}-audience`"
        v-model="audience"
        :options="audienceOptions"
        :placeholder="audiencePlaceholder"
        :disabled="disabled"
      />
    </FormField>
  </div>
</template>
