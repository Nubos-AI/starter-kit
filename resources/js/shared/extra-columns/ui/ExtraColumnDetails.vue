<script setup lang="ts">
import { useI18n } from '@/shared/composables/useI18n';
import DetailItem from '@/shared/ui/DetailItem.vue';
import type { ExtraColumnDefinition, ExtraColumnValues } from '../types/extraColumns';
import { formatExtraColumnValue } from '../utils/formatExtraColumnValue';

defineProps<{
  definitions: ExtraColumnDefinition[];
  values: ExtraColumnValues | null | undefined;
}>();

const { t, n, d } = useI18n();
</script>

<template>
  <div class="contents" data-extra-column-details>
    <template v-for="definition in definitions" :key="definition.key">
      <DetailItem
        v-if="formatExtraColumnValue(definition, values?.[definition.key], { t, n, d }) !== ''"
        :label="definition.label"
        :data-extra-column="definition.key"
      >
        {{ formatExtraColumnValue(definition, values?.[definition.key], { t, n, d }) }}
      </DetailItem>
    </template>
  </div>
</template>
