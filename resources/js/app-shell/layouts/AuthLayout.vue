<script setup lang="ts">
import type { InertiaLinkProps } from '@inertiajs/vue3';
import { usePage } from '@inertiajs/vue3';
import { useI18n } from '@/shared/composables/useI18n';
import { provideSharedUiExtensions } from '@/shared/composables/useUiExtensions';
import UiExtensionPoint from '@/shared/ui/UiExtensionPoint.vue';
import AuthLayout from './AuthSimpleLayout.vue';

const { t } = useI18n();

const page = usePage();

provideSharedUiExtensions();

const {
  title = '',
  description = '',
  homeHref,
  brandName,
} = defineProps<{
  title?: string;
  description?: string;
  homeHref?: NonNullable<InertiaLinkProps['href']>;
  brandName?: string;
}>();
</script>

<template>
  <AuthLayout :title="t(title)" :description="t(description)" :home-href="homeHref" :brand-name="brandName">
    <template v-if="$slots.logo" #logo>
      <slot name="logo" />
    </template>
    <slot />
    <UiExtensionPoint :name="`pages.${page.component}.after`" />
    <template v-if="$slots.footer" #footer>
      <slot name="footer" />
    </template>
  </AuthLayout>
</template>
