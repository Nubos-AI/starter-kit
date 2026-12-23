<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { login } from '@/routes';
import { send } from '@/routes/verification/request';
import { useI18n } from '@/shared/composables/useI18n';
import AlertError from '@/shared/ui/AlertError.vue';
import FormField from '@/shared/ui/FormField.vue';
import { Button } from '@/shared/ui/primitives/button';
import { Input } from '@/shared/ui/primitives/input';
import { Spinner } from '@/shared/ui/primitives/spinner';
import TextLink from '@/shared/ui/TextLink.vue';

const { t } = useI18n();

defineOptions({
  layout: {
    title: 'i18n.pages.auth.request_email_verification.request_a_new_verification_link',
    description: 'i18n.pages.auth.request_email_verification.enter_the_address_you_registered_with',
  },
});

defineProps<{
  status?: string;
  linkError?: string | null;
}>();
</script>

<template>
  <Head :title="t('i18n.pages.auth.request_email_verification.request_a_new_verification_link')" />

  <div v-if="status" class="text-center text-sm font-medium text-success">
    {{ status }}
  </div>

  <AlertError v-if="linkError" :message="linkError" data-link-error />

  <Form v-bind="send.form()" v-slot="{ errors, processing }" class="grid gap-6">
    <FormField for="email" :label="t('i18n.pages.auth.request_email_verification.email_address')" :error="errors.email">
      <Input
        id="email"
        type="email"
        name="email"
        autocomplete="off"
        autofocus
        :placeholder="t('i18n.pages.auth.request_email_verification.email_example_com')"
      />
    </FormField>

    <Button :disabled="processing" data-test="request-email-verification">
      <Spinner v-if="processing" />
      {{ t('i18n.pages.auth.request_email_verification.send_verification_link') }}
    </Button>
  </Form>

  <div class="space-x-1 text-center text-sm text-muted-foreground">
    <span>{{ t('i18n.pages.auth.request_email_verification.or_return_to') }}</span>
    <TextLink :href="login()">{{ t('i18n.pages.auth.request_email_verification.sign_in') }}</TextLink>
  </div>
</template>
