<script setup lang="ts">
import type { LinkComponentBaseProps, Method } from '@inertiajs/core';
import { Link } from '@inertiajs/vue3';

type Props = {
  href: LinkComponentBaseProps['href'];
  tabindex?: number;
  method?: Method;
  as?: string;
  external?: boolean;
};

const props = withDefaults(defineProps<Props>(), {
  tabindex: undefined,
  method: undefined,
  as: undefined,
  external: false,
});

const linkClass =
  'text-foreground underline decoration-subtlest underline-offset-4 transition-colors duration-300 ease-out hover:decoration-current!';
</script>

<template>
  <a
    v-if="props.external && typeof props.href === 'string'"
    :href="props.href"
    :tabindex="props.tabindex"
    target="_blank"
    rel="noopener noreferrer"
    :class="linkClass"
  >
    <slot />
  </a>
  <Link v-else :href="props.href" :tabindex="props.tabindex" :method="props.method" :as="props.as" :class="linkClass">
    <slot />
  </Link>
</template>
