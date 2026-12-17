<script setup lang="ts">
import type { InertiaLinkProps } from '@inertiajs/vue3';
import { Link } from '@inertiajs/vue3';
import { home } from '@/routes';
import AppLogoIcon from '@/shared/ui/AppLogoIcon.vue';

const props = withDefaults(
  defineProps<{
    title?: string;
    description?: string;
    homeHref?: NonNullable<InertiaLinkProps['href']>;
    brandName?: string;
  }>(),
  {
    title: undefined,
    description: undefined,
    homeHref: undefined,
    brandName: undefined,
  },
);
</script>

<template>
  <div class="flex min-h-svh flex-col items-center justify-center gap-6 bg-background p-6 md:p-10">
    <div class="w-full max-w-sm">
      <div class="flex flex-col gap-8">
        <div class="flex flex-col items-center gap-4">
          <Link :href="props.homeHref ?? home()" class="flex flex-col items-center gap-2 font-medium">
            <div class="mb-1 flex h-9 w-9 items-center justify-center rounded-md">
              <slot name="logo">
                <AppLogoIcon class="size-9" />
              </slot>
            </div>
            <span v-if="props.brandName !== undefined" data-auth-brand-name>{{ props.brandName }}</span>
            <span class="sr-only">{{ props.title }}</span>
          </Link>
          <div class="space-y-2 text-center">
            <h1 class="text-xl font-medium">{{ props.title }}</h1>
            <p class="text-center text-sm text-muted-foreground">
              {{ props.description }}
            </p>
          </div>
        </div>
        <slot />
        <slot name="footer" />
      </div>
    </div>
  </div>
</template>
