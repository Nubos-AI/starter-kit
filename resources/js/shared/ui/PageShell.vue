<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed, inject } from 'vue';
import { embeddedPageShellKey } from '@/shared/lib/pageShell';
import Heading from '@/shared/ui/Heading.vue';

const props = withDefaults(
  defineProps<{
    title: string;
    description?: string;
    headTitle?: string;
    fill?: boolean;
  }>(),
  {
    description: undefined,
    headTitle: undefined,
    fill: false,
  },
);

const isEmbedded = inject(embeddedPageShellKey, false);

const shellClass = computed<string>(() => {
  const padding = isEmbedded ? '' : ' p-3';

  return props.fill ? `relative flex h-full min-h-0 flex-1 flex-col gap-6${padding}` : `flex flex-col gap-6${padding}`;
});
</script>

<template>
  <div
    :class="shellClass"
    data-page-shell
    :data-page-shell-embedded="isEmbedded ? '' : undefined"
    :data-page-shell-fill="props.fill ? '' : undefined"
  >
    <Head :title="props.headTitle ?? props.title" />
    <slot name="before" />
    <div class="flex flex-wrap items-start justify-between gap-4" data-page-header>
      <Heading variant="small" class="min-w-0 break-words" :title="props.title" :description="props.description" />
      <slot name="actions" />
    </div>
    <slot />
  </div>
</template>
