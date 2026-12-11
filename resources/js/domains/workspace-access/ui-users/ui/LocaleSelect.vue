<script setup lang="ts">
import { useI18n } from '@/shared/composables/useI18n';
import type { SelectOption } from '@/shared/types/ui';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/shared/ui/primitives/select';

const { t } = useI18n();

const props = withDefaults(
  defineProps<{
    id: string;
    options: SelectOption[];
    name?: string;
    invalid?: boolean;
  }>(),
  { name: 'locale', invalid: false },
);

const model = defineModel<string>({ required: true });
</script>

<template>
  <div>
    <Select v-model="model" :name="props.name">
      <SelectTrigger :id="props.id" class="w-full" :aria-invalid="props.invalid || undefined" data-locale-select>
        <SelectValue :placeholder="t('i18n.components.locale_select.browser_language')" />
      </SelectTrigger>
      <SelectContent>
        <SelectItem v-for="option in props.options" :key="option.value" :value="option.value">
          {{ option.label }}
        </SelectItem>
      </SelectContent>
    </Select>
  </div>
</template>
