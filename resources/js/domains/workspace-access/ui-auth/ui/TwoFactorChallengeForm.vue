<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { ref } from 'vue';
import InputError from '@/shared/ui/InputError.vue';
import { Button } from '@/shared/ui/primitives/button';
import { Input } from '@/shared/ui/primitives/input';
import { InputOTP, InputOTPGroup, InputOTPSlot } from '@/shared/ui/primitives/input-otp';
import { Spinner } from '@/shared/ui/primitives/spinner';

export interface TwoFactorChallengeCopy {
  continue: string;
  orYouCan: string;
  useRecoveryCode: string;
  useAuthenticationCode: string;
  recoveryCodePlaceholder: string;
}

const props = withDefaults(
  defineProps<{
    action: string;
    copy: TwoFactorChallengeCopy;
    codeInputId?: string;
  }>(),
  { codeInputId: 'otp' },
);

const showRecoveryInput = defineModel<boolean>('recovery', { default: false });
const code = ref<string>('');

function toggleRecoveryMode(clearErrors: () => void): void {
  showRecoveryInput.value = !showRecoveryInput.value;
  clearErrors();
  code.value = '';
}
</script>

<template>
  <Form
    :action="props.action"
    method="post"
    class="grid gap-4"
    reset-on-error
    data-two-factor-challenge-form
    @error="code = ''"
    #default="{ errors, processing, clearErrors }"
  >
    <div v-if="!showRecoveryInput" class="flex flex-col items-center gap-3 text-center">
      <input type="hidden" name="code" :value="code" />
      <InputOTP :id="props.codeInputId" v-model="code" :maxlength="6" :disabled="processing" autofocus>
        <InputOTPGroup>
          <InputOTPSlot v-for="index in 6" :key="index" :index="index - 1" />
        </InputOTPGroup>
      </InputOTP>
      <InputError :message="errors.code" />
    </div>

    <div v-else class="grid gap-2">
      <Input
        name="recovery_code"
        type="text"
        :placeholder="props.copy.recoveryCodePlaceholder"
        :aria-label="props.copy.recoveryCodePlaceholder"
        autocomplete="one-time-code"
        autofocus
        required
        data-two-factor-challenge-recovery
      />
      <InputError :message="errors.recovery_code" />
    </div>

    <Button type="submit" class="w-full" :disabled="processing" data-two-factor-challenge-submit>
      <Spinner v-if="processing" />
      {{ props.copy.continue }}
    </Button>

    <div class="text-center text-sm text-muted-foreground">
      <span>{{ props.copy.orYouCan }} </span>
      <Button
        type="button"
        variant="link"
        size="sm"
        class="h-auto p-0 text-foreground underline decoration-subtlest underline-offset-4 transition-colors duration-300 ease-out hover:decoration-current!"
        data-two-factor-challenge-toggle
        @click="() => toggleRecoveryMode(clearErrors)"
      >
        {{ showRecoveryInput ? props.copy.useAuthenticationCode : props.copy.useRecoveryCode }}
      </Button>
    </div>
  </Form>
</template>
