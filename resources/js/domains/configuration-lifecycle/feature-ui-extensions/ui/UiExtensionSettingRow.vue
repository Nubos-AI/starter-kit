<script setup lang="ts">
import { computed } from 'vue';
import type { WritableComputedRef } from 'vue';
import { useI18n } from '@/shared/composables/useI18n';
import type { SelectOption } from '@/shared/types/ui';
import PlacementSettingRow from '@/shared/ui/PlacementSettingRow.vue';
import type { UiExtensionContribution, UiExtensionSettingDraft } from '../types/uiExtensions';

const props = defineProps<{
  index: number;
  contribution: UiExtensionContribution;
  roleOptions: SelectOption[];
  disabled: boolean;
  errors: Record<string, string | undefined>;
}>();

const draft = defineModel<UiExtensionSettingDraft>({ required: true });

const { t } = useI18n();

function field<K extends keyof UiExtensionSettingDraft>(key: K): WritableComputedRef<UiExtensionSettingDraft[K]> {
  return computed<UiExtensionSettingDraft[K]>({
    get: () => draft.value[key],
    set: (value) => {
      draft.value = { ...draft.value, [key]: value };
    },
  });
}

const isEnabled = field('is_enabled');
const position = field('position');
const roleIds = field('role_ids');
</script>

<template>
  <PlacementSettingRow
    v-model:is-enabled="isEnabled"
    v-model:position="position"
    v-model:audience="roleIds"
    :id-prefix="`ui-extension-${props.index}`"
    :label="props.contribution.label"
    :description="t('i18n.pages.ui_extensions.edit.module', { value1: props.contribution.module })"
    :position-label="t('i18n.pages.ui_extensions.edit.position')"
    :position-hint="t('i18n.pages.ui_extensions.edit.position_hint', { value1: props.contribution.order })"
    :audience-label="t('i18n.pages.ui_extensions.edit.roles')"
    :audience-hint="t('i18n.pages.ui_extensions.edit.roles_hint')"
    :audience-placeholder="t('i18n.pages.ui_extensions.edit.all_roles')"
    :audience-options="props.roleOptions"
    :enabled-error="props.errors[`settings.${props.index}.is_enabled`]"
    :position-error="props.errors[`settings.${props.index}.position`]"
    :audience-error="props.errors[`settings.${props.index}.role_ids`]"
    :disabled="props.disabled"
    :data-ui-extension="props.contribution.id"
  />
</template>
