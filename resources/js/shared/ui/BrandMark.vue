<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { getInitials } from '@/shared/composables/useInitials';
import { cn } from '@/shared/lib/utils';

const props = withDefaults(
  defineProps<{
    name: string;
    logoUrl?: string | null;
    markClass?: HTMLAttributes['class'];
    class?: HTMLAttributes['class'];
  }>(),
  {
    logoUrl: null,
    markClass: 'bg-primary text-primary-foreground',
    class: undefined,
  },
);
</script>

<template>
  <img
    v-if="props.logoUrl !== null"
    :src="props.logoUrl"
    :alt="props.name"
    :class="cn('size-full object-contain', props.class)"
    data-brand-mark-logo
  />
  <span
    v-else
    aria-hidden="true"
    :class="cn('flex size-full items-center justify-center rounded-md text-sm font-bold', props.markClass, props.class)"
    data-brand-mark-initials
    >{{ getInitials(props.name) }}</span
  >
</template>
