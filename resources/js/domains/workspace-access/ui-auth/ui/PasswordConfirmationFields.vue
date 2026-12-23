<script setup lang="ts">
import { computed } from 'vue';
import FormField from '@/shared/ui/FormField.vue';
import PasswordInput from './PasswordInput.vue';

const props = withDefaults(
  defineProps<{
    passwordLabel: string;
    confirmationLabel: string;
    passwordRules?: string;
    passwordHint?: string;
    passwordError?: string;
    confirmationError?: string;
    required?: boolean;
    autofocus?: boolean;
    firstTabindex?: number;
    idPrefix?: string;
    disabled?: boolean;
  }>(),
  { required: false, autofocus: false, idPrefix: '', disabled: false },
);

const password = defineModel<string>('password');
const confirmation = defineModel<string>('confirmation');

const passwordId = computed<string>(() => `${props.idPrefix}password`);
const confirmationId = computed<string>(() => `${props.idPrefix}password_confirmation`);

const confirmationTabindex = computed<number | undefined>(() =>
  props.firstTabindex === undefined ? undefined : props.firstTabindex + 1,
);
</script>

<template>
  <div class="contents" data-password-confirmation-fields>
    <FormField :for="passwordId" :label="props.passwordLabel" :hint="props.passwordHint" :error="props.passwordError">
      <PasswordInput
        :id="passwordId"
        v-model="password"
        name="password"
        autocomplete="new-password"
        :required="props.required || undefined"
        :disabled="props.disabled || undefined"
        :autofocus="props.autofocus || undefined"
        :tabindex="props.firstTabindex"
        :placeholder="props.passwordLabel"
        :passwordrules="props.passwordRules"
      />
    </FormField>

    <FormField :for="confirmationId" :label="props.confirmationLabel" :error="props.confirmationError">
      <PasswordInput
        :id="confirmationId"
        v-model="confirmation"
        name="password_confirmation"
        autocomplete="new-password"
        :required="props.required || undefined"
        :disabled="props.disabled || undefined"
        :tabindex="confirmationTabindex"
        :placeholder="props.confirmationLabel"
        :passwordrules="props.passwordRules"
      />
    </FormField>
  </div>
</template>
