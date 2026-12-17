<script setup lang="ts">
import { provide } from 'vue';
import { embeddedPageShellKey } from '@/shared/lib/pageShell';
import type { SectionNavEntry } from '@/shared/types/navigation';
import Heading from '@/shared/ui/Heading.vue';
import SectionNav from '@/shared/ui/SectionNav.vue';

defineOptions({ inheritAttrs: false });

const props = withDefaults(
  defineProps<{
    title: string;
    description?: string;
    entries: SectionNavEntry[];
    label: string;
  }>(),
  { description: undefined },
);

provide(embeddedPageShellKey, true);
</script>

<template>
  <div class="flex h-full min-h-0 flex-col gap-6 p-3" data-section-layout>
    <Heading variant="small" :title="props.title" :description="props.description" />

    <SectionNav v-bind="$attrs" :entries="props.entries" :label="props.label">
      <template v-if="$slots.append" #append>
        <slot name="append" />
      </template>

      <slot />
    </SectionNav>
  </div>
</template>
