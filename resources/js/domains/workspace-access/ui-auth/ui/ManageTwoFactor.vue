<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { ShieldCheck } from '@lucide/vue';
import { computed, onUnmounted, ref } from 'vue';
import { useTwoFactorAuth } from '@/domains/workspace-access/data';
import { disable, enable } from '@/routes/two-factor';
import { useI18n } from '@/shared/composables/useI18n';
import CardSection from '@/shared/ui/CardSection.vue';
import InputError from '@/shared/ui/InputError.vue';
import { Button } from '@/shared/ui/primitives/button';
import SecondFactorCodeField from './SecondFactorCodeField.vue';
import TwoFactorRecoveryCodes from './TwoFactorRecoveryCodes.vue';
import type { TwoFactorSetupData } from './TwoFactorSetupModal.vue';
import TwoFactorSetupModal from './TwoFactorSetupModal.vue';

const { t } = useI18n();

export type Props = {
  canManageTwoFactor?: boolean;
  requiresConfirmation?: boolean;
  twoFactorEnabled?: boolean;
  description?: string;
  canDisable?: boolean;
  enableUrl?: string;
  confirmUrl?: string;
  disableUrl?: string;
  regenerateRecoveryCodesUrl?: string;
  confirmErrorBag?: string | null;
  setupData?: TwoFactorSetupData;
  recoveryCodes?: string[] | null;
  requiresSecondFactor?: boolean;
};

const props = withDefaults(defineProps<Props>(), {
  canManageTwoFactor: false,
  requiresConfirmation: false,
  twoFactorEnabled: false,
  description: undefined,
  canDisable: true,
  enableUrl: undefined,
  confirmUrl: undefined,
  disableUrl: undefined,
  regenerateRecoveryCodesUrl: undefined,
  confirmErrorBag: 'confirmTwoFactorAuthentication',
  setupData: undefined,
  recoveryCodes: undefined,
  requiresSecondFactor: false,
});

const { hasSetupData, clearTwoFactorAuthData } = useTwoFactorAuth();
const showSetupModal = ref<boolean>(false);

const isSetupStarted = computed<boolean>(() =>
  props.setupData === undefined ? hasSetupData.value : props.setupData.qrCodeSvg !== null,
);

const enableForm = computed(() =>
  props.enableUrl === undefined ? enable.form() : { action: props.enableUrl, method: 'post' as const },
);

const disableForm = computed(() =>
  props.disableUrl === undefined ? disable.form() : { action: props.disableUrl, method: 'delete' as const },
);

onUnmounted(() => clearTwoFactorAuthData());
</script>

<template>
  <CardSection
    v-if="canManageTwoFactor"
    :title="t('i18n.components.manage_two_factor.two_factor_authentication')"
    :description="description ?? t('i18n.components.manage_two_factor.manage_your_two_factor_authentication_settings')"
    data-manage-two-factor
  >
    <div v-if="!twoFactorEnabled" class="flex flex-col items-start gap-4">
      <p class="text-sm text-muted-foreground">
        {{ t('i18n.components.manage_two_factor.when_two_factor_authentication_is_enabled_signing_in_requires') }}
      </p>

      <Button v-if="isSetupStarted" @click="showSetupModal = true">
        <ShieldCheck />{{ t('i18n.components.manage_two_factor.continue_setup') }}
      </Button>
      <Form
        v-else
        v-bind="enableForm"
        class="flex flex-col items-start gap-2"
        @success="showSetupModal = true"
        #default="{ errors, processing }"
      >
        <Button type="submit" :disabled="processing">
          {{ t('i18n.components.manage_two_factor.enable_two_factor_authentication') }}
        </Button>
        <InputError :message="errors.code" />
      </Form>
    </div>

    <div v-else class="flex flex-col items-start gap-4">
      <p class="text-sm text-muted-foreground">
        {{ t('i18n.components.manage_two_factor.signing_in_requires_an_additional_random_security_code_from') }}
      </p>

      <Form
        v-if="canDisable"
        v-bind="disableForm"
        class="flex flex-col items-start gap-4"
        #default="{ errors, processing }"
      >
        <SecondFactorCodeField v-if="requiresSecondFactor" input-id="disable-two-factor-code" :error="errors.code" />
        <Button variant="destructive" type="submit" :disabled="processing">
          {{ t('i18n.components.manage_two_factor.disable_two_factor_authentication') }}
        </Button>
      </Form>
    </div>

    <TwoFactorRecoveryCodes
      v-if="twoFactorEnabled"
      :codes="recoveryCodes"
      :regenerate-url="regenerateRecoveryCodesUrl"
      :requires-second-factor="requiresSecondFactor"
    />

    <TwoFactorSetupModal
      v-model:isOpen="showSetupModal"
      :requiresConfirmation="requiresConfirmation"
      :twoFactorEnabled="twoFactorEnabled"
      :confirm-url="confirmUrl"
      :confirm-error-bag="confirmErrorBag"
      :setup-data="setupData"
    />
  </CardSection>
</template>
