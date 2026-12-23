<script setup lang="ts">
import { Head, setLayoutProps } from '@inertiajs/vue3';
import { ref, watchEffect } from 'vue';
import { TwoFactorChallengeForm } from '@/domains/workspace-access/ui-auth';
import { store } from '@/routes/two-factor/login';
import { useI18n } from '@/shared/composables/useI18n';

const { scoped } = useI18n();
const label = scoped('i18n.pages.auth.two_factor_challenge');

const showRecoveryInput = ref<boolean>(false);

watchEffect(() => {
  setLayoutProps(
    showRecoveryInput.value
      ? {
          title: label('recovery_code'),
          description: label('please_confirm_access_to_your_account_using_one_of'),
        }
      : {
          title: label('authentication_code'),
          description: label('enter_the_authentication_code_from_your_authenticator_app'),
        },
  );
});
</script>

<template>
  <div class="contents" data-two-factor-challenge>
    <Head :title="label('two_factor_authentication')" />

    <TwoFactorChallengeForm
      v-model:recovery="showRecoveryInput"
      :action="store.url()"
      :copy="{
        continue: label('continue'),
        orYouCan: label('or_you_can'),
        useRecoveryCode: label('sign_in_with_a_recovery_code'),
        useAuthenticationCode: label('sign_in_with_an_authentication_code'),
        recoveryCodePlaceholder: label('enter_recovery_code'),
      }"
    />
  </div>
</template>
