<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import UiExtensionSettingsController from '@/actions/App/Http/Controllers/Modules/UiExtensionSettingsController';
import { useI18n } from '@/shared/composables/useI18n';
import { useSectionTabs } from '@/shared/composables/useSectionTabs';
import type { SectionTabDefinition } from '@/shared/composables/useSectionTabs';
import { useUnsavedChanges } from '@/shared/composables/useUnsavedChanges';
import type { SelectOption } from '@/shared/types/ui';
import CardSection from '@/shared/ui/CardSection.vue';
import EmptyState from '@/shared/ui/EmptyState.vue';
import FormActions from '@/shared/ui/FormActions.vue';
import PageShell from '@/shared/ui/PageShell.vue';
import ReadOnlyNotice from '@/shared/ui/ReadOnlyNotice.vue';
import SectionNav from '@/shared/ui/SectionNav.vue';
import SectionPanel from '@/shared/ui/SectionPanel.vue';
import UnsavedChangesDialog from '@/shared/ui/UnsavedChangesDialog.vue';
import type { UiExtensionArea, UiExtensionContribution, UiExtensionSettingDraft } from '../../types/uiExtensions';
import UiExtensionSettingRow from '../../ui/UiExtensionSettingRow.vue';
import { draftsOf, groupByArea, settingsPayload } from '../../utils/uiExtensionSettings';

const props = defineProps<{
  contributions: UiExtensionContribution[];
  areas: UiExtensionArea[];
  roleOptions: SelectOption[];
  canUpdate: boolean;
}>();

const { t } = useI18n();

const drafts = ref<UiExtensionSettingDraft[]>(draftsOf(props.contributions));

const groups = computed(() => groupByArea(props.contributions, props.areas));

const { isDirty, promptOpen, requestLeave, confirmLeave, cancelLeave, markSaved } = useUnsavedChanges({
  values: () => drafts.value,
  backHref: UiExtensionSettingsController.edit.url(),
});

const form = useForm<{ settings: ReturnType<typeof settingsPayload> }>({ settings: settingsPayload(drafts.value) });

const errors = computed<Record<string, string | undefined>>(() => form.errors);

const sectionDefinitions = (): SectionTabDefinition[] =>
  groups.value.map((group) => ({
    key: group.area,
    title: group.label,
    fields: group.points.flatMap((point) => point.entries.map((entry) => `settings.${entry.index}`)),
  }));

const { active: activeSection, sections, revealErrors } = useSectionTabs(sectionDefinitions, () => form.errors);

function save(): void {
  form
    .transform(() => ({ settings: settingsPayload(drafts.value) }))
    .put(UiExtensionSettingsController.update.url(), {
      preserveScroll: true,
      onSuccess: markSaved,
      onError: revealErrors,
    });
}
</script>

<template>
  <PageShell
    :title="t('i18n.pages.ui_extensions.edit.title')"
    :description="t('i18n.pages.ui_extensions.edit.description')"
  >
    <ReadOnlyNotice
      v-if="!canUpdate"
      :reason="t('i18n.pages.ui_extensions.edit.read_only')"
      data-ui-extensions-read-only
    />

    <EmptyState
      v-if="groups.length === 0"
      variant="inline"
      :description="t('i18n.pages.ui_extensions.edit.empty')"
      data-ui-extensions-empty
    />

    <SectionNav
      v-else
      v-model="activeSection"
      :entries="sections"
      :label="t('i18n.pages.ui_extensions.edit.sections.label')"
    >
      <SectionPanel v-for="group in groups" :key="group.area" :section="group.area" :actions="canUpdate">
        <CardSection
          v-for="point in group.points"
          :key="point.point"
          :title="point.label"
          :description="point.hint"
          :data-ui-extension-point="point.point"
        >
          <UiExtensionSettingRow
            v-for="entry in point.entries"
            :key="entry.contribution.id"
            v-model="drafts[entry.index]"
            :index="entry.index"
            :contribution="entry.contribution"
            :role-options="roleOptions"
            :disabled="!canUpdate"
            :errors="errors"
          />
        </CardSection>
      </SectionPanel>

      <template v-if="canUpdate" #actions>
        <FormActions :dirty="isDirty" :processing="form.processing" type="button" @save="save" @cancel="requestLeave" />
      </template>
    </SectionNav>

    <UnsavedChangesDialog :open="promptOpen" @confirm="confirmLeave" @cancel="cancelLeave" />
  </PageShell>
</template>
