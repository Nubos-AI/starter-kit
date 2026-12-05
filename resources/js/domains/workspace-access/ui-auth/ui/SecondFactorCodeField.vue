<script setup lang="ts">
import { useI18n } from '@/shared/composables/useI18n';
import FormField from '@/shared/ui/FormField.vue';
import { Input } from '@/shared/ui/primitives/input';

defineProps<{ inputId: string; error?: string }>();

const code = defineModel<string>({ default: '' });

const { t } = useI18n();
</script>

<template>
  <FormField
    :label="t('i18n.components.second_factor_code_field.label')"
    :for="inputId"
    :hint="t('i18n.components.second_factor_code_field.hint')"
    :error="error"
    class="sm:max-w-sm"
    data-second-factor-code
  >
    <Input :id="inputId" v-model="code" name="code" autocomplete="one-time-code" maxlength="64" required />
  </FormField>
</template>
