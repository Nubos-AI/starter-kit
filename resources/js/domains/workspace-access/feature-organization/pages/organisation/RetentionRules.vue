<script setup lang="ts">
import { useI18n } from '@/shared/composables/useI18n';
import EmptyState from '@/shared/ui/EmptyState.vue';
import PageShell from '@/shared/ui/PageShell.vue';
import ReadOnlyNotice from '@/shared/ui/ReadOnlyNotice.vue';
import type { RetentionCategoryRow } from '../../types';
import RetentionRuleCard from '../../ui/RetentionRuleCard.vue';

const { scoped } = useI18n();
const label = scoped('i18n.pages.organisation.retention');

defineProps<{
  categories: RetentionCategoryRow[];
  canUpdate: boolean;
}>();
</script>

<template>
  <PageShell :title="label('title')" :description="label('description')">
    <ReadOnlyNotice v-if="!canUpdate" :reason="label('read_only')" data-retention-read-only />
    <EmptyState v-if="categories.length === 0" :description="label('empty')" />
    <RetentionRuleCard
      v-for="category in categories"
      :key="category.key"
      :category="category"
      :can-update="canUpdate"
    />
  </PageShell>
</template>
