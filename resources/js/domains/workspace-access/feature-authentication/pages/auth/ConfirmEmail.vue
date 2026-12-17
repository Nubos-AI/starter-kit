<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import { confirm } from '@/routes/verification';
import { useI18n } from '@/shared/composables/useI18n';
import FormField from '@/shared/ui/FormField.vue';
import { Button } from '@/shared/ui/primitives/button';
import { Input } from '@/shared/ui/primitives/input';
import { Spinner } from '@/shared/ui/primitives/spinner';

const { t } = useI18n();

defineOptions({
  layout: {
    title: 'i18n.pages.auth.confirm_email.confirm_your_email_address',
    description: 'i18n.pages.auth.confirm_email.only_confirm_if_you_registered_yourself',
  },
});

const props = defineProps<{
  id: string;
  hash: string;
  expires: string;
  signature: string;
  email: string;
}>();

const address = ref<string>(props.email);
</script>

<template>
  <Head :title="t('i18n.pages.auth.confirm_email.confirm_your_email_address')" />

  <Form v-bind="confirm.form({ id, hash }, { query: { expires, signature } })" v-slot="{ errors, processing }">
    <div class="grid gap-6">
      <FormField for="email" :label="t('i18n.pages.auth.confirm_email.email_address')" :error="errors.email">
        <Input id="email" v-model="address" type="email" autocomplete="email" readonly />
      </FormField>

      <Button type="submit" :disabled="processing" data-test="confirm-email">
        <Spinner v-if="processing" />
        {{ t('i18n.pages.auth.confirm_email.confirm') }}
      </Button>
    </div>
  </Form>
</template>
