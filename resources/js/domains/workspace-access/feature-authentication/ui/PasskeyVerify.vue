<script setup lang="ts">
import type { UrlMethodPair } from '@inertiajs/core';
import { router } from '@inertiajs/vue3';
import { usePasskeyVerify } from '@laravel/passkeys/vue';
import { KeyRound } from '@lucide/vue';
import { useI18n } from '@/shared/composables/useI18n';
import InputError from '@/shared/ui/InputError.vue';
import { Button } from '@/shared/ui/primitives/button';
import { Spinner } from '@/shared/ui/primitives/spinner';
import AuthDivider from './AuthDivider.vue';

const { t } = useI18n();

type Props = {
  routes?: {
    options: UrlMethodPair;
    submit: UrlMethodPair;
  };
  label?: string;
  loadingLabel?: string;
  separator?: string;
  hideSeparator?: boolean;
};

const props = defineProps<Props>();

const { verify, isLoading, error, isSupported } = usePasskeyVerify({
  ...(props.routes
    ? {
        routes: {
          options: props.routes.options.url,
          submit: props.routes.submit.url,
        },
      }
    : {}),
  onSuccess: (response) => {
    router.visit(response.redirect ?? '/dashboard');
  },
});
</script>

<template>
  <div v-if="isSupported" class="grid gap-6">
    <div class="grid gap-2">
      <Button type="button" variant="outline" :disabled="isLoading" @click="verify">
        <Spinner v-if="isLoading" />
        <KeyRound v-else class="size-4" />
        {{
          isLoading
            ? (props.loadingLabel ?? t('i18n.components.passkey_verify.signing_in'))
            : (props.label ?? t('i18n.components.passkey_verify.sign_in_with_a_passkey'))
        }}
      </Button>

      <InputError class="text-center" :message="error ?? undefined" />
    </div>

    <AuthDivider
      v-if="!props.hideSeparator"
      :label="props.separator ?? t('i18n.components.passkey_verify.or_continue_with_your_email_address')"
    />
  </div>
</template>
