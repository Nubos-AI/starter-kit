<script setup lang="ts">
import { Form, Head, router, setLayoutProps } from '@inertiajs/vue3';
import { watchEffect } from 'vue';
import LoginIdentificationController from '@/actions/App/Http/Controllers/Sso/LoginIdentificationController';
import SsoLoginController from '@/actions/App/Http/Controllers/Sso/SsoLoginController';
import { PasswordInput } from '@/domains/workspace-access/ui-auth';
import { store } from '@/routes/login';
import { request } from '@/routes/password';
import { request as requestVerification } from '@/routes/verification';
import { useI18n } from '@/shared/composables/useI18n';
import AlertError from '@/shared/ui/AlertError.vue';
import FormField from '@/shared/ui/FormField.vue';
import InputError from '@/shared/ui/InputError.vue';
import { Button } from '@/shared/ui/primitives/button';
import { Input } from '@/shared/ui/primitives/input';
import { Spinner } from '@/shared/ui/primitives/spinner';
import TextLink from '@/shared/ui/TextLink.vue';
import AuthDivider from '../../ui/AuthDivider.vue';
import PasskeyVerify from '../../ui/PasskeyVerify.vue';

interface LoginIdentity {
  email: string;
  singleSignOn: 'microsoft' | 'generic' | null;
}

const props = defineProps<{
  status?: string;
  canResetPassword: boolean;
  ssoError?: string | null;
  identity?: LoginIdentity | null;
}>();

const { scoped } = useI18n();
const label = scoped('i18n.pages.auth.login');

watchEffect(() => {
  setLayoutProps(
    props.identity
      ? { title: label('enter_your_password'), description: props.identity.email }
      : { title: label('sign_in'), description: label('enter_your_email_address_to_continue') },
  );
});

function back(): void {
  router.delete(LoginIdentificationController.destroy.url());
}
</script>

<template>
  <div class="grid gap-6" :data-login-step="identity ? 'credentials' : 'email'">
    <Head :title="label('sign_in')" />

    <div v-if="status" class="text-center text-sm font-medium text-success">
      {{ status }}
    </div>

    <AlertError v-if="ssoError" :errors="[ssoError]" :title="label('sso_error_title')" data-sso-error />

    <template v-if="!identity">
      <Form v-bind="LoginIdentificationController.store.form()" v-slot="{ errors, processing }" class="grid gap-6">
        <FormField for="email" :label="label('email_address')" :error="errors.email">
          <Input
            id="email"
            type="email"
            name="email"
            required
            autofocus
            autocomplete="username"
            :placeholder="label('email_example_com')"
          />
        </FormField>

        <Button type="submit" :disabled="processing" data-login-identify>
          <Spinner v-if="processing" />
          {{ label('continue') }}
        </Button>
      </Form>

      <PasskeyVerify hide-separator />
    </template>

    <template v-else>
      <template v-if="identity.singleSignOn">
        <Form v-bind="SsoLoginController.redirect.form()" v-slot="{ errors, processing }" class="grid gap-2">
          <input type="hidden" name="email" :value="identity.email" />
          <Button type="submit" variant="outline" :disabled="processing" data-sso-start>
            <Spinner v-if="processing" />
            {{ identity.singleSignOn === 'microsoft' ? label('continue_with_microsoft') : label('continue_with_sso') }}
          </Button>
          <InputError :message="errors.email" />
        </Form>

        <AuthDivider :label="label('or')" />
      </template>

      <Form v-bind="store.form()" :reset-on-success="['password']" v-slot="{ errors, processing }" class="grid gap-4">
        <input type="hidden" name="email" :value="identity.email" autocomplete="username" />

        <FormField for="password" :label="label('password')" :error="errors.password ?? errors.email">
          <PasswordInput
            id="password"
            name="password"
            required
            :autofocus="!identity.singleSignOn"
            autocomplete="current-password"
            :placeholder="label('password')"
          />
        </FormField>

        <TextLink v-if="canResetPassword" :href="request()" class="text-sm">
          {{ label('forgot_password') }}
        </TextLink>

        <TextLink :href="requestVerification()" class="text-sm" data-request-verification>
          {{ label('registration_not_confirmed_yet') }}
        </TextLink>

        <div class="grid gap-2">
          <Button type="submit" :disabled="processing" data-test="login-button">
            <Spinner v-if="processing" />
            {{ label('continue') }}
          </Button>
          <Button type="button" variant="outline" data-login-back @click="back">
            {{ label('back') }}
          </Button>
        </div>
      </Form>
    </template>
  </div>
</template>
