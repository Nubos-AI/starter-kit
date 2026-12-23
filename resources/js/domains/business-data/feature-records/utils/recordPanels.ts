import { buildFieldSections } from '@/domains/business-data/ui-record-field';
import type { FieldGroupRow } from '@/domains/business-data/ui-record-field';
import type { FieldDefinition } from '@/shared/types/fields';
import type { UiExtension, UiExtensionState } from '@/shared/types/modules';

export const RELATIONS_PANEL_ID = 'relations';

export const RECORD_PANEL_POINTS = [
  'records.form.sections',
  'tabs.record-detail-tabs.triggers',
  'tabs.record-detail-tabs.triggers.before',
] as const;

export interface RecordPanel {
  id: string;
  label: string;
}

function isRecordPanelExtension(extension: UiExtension): boolean {
  return RECORD_PANEL_POINTS.some((point) => point === extension.point);
}

export function buildRecordPanels(
  fields: FieldDefinition[],
  groups: FieldGroupRow[],
  hasRelationships: boolean,
  relationsLabel: string,
  extensions: UiExtension[] = [],
): RecordPanel[] {
  const relations: RecordPanel[] = hasRelationships ? [{ id: RELATIONS_PANEL_ID, label: relationsLabel }] : [];

  return [
    ...relations,
    ...buildFieldSections(fields, groups).map((section): RecordPanel => ({
      id: section.id,
      label: section.label,
    })),
    ...extensions.filter(isRecordPanelExtension).map((extension): RecordPanel => ({
      id: extension.id,
      label: extension.label,
    })),
  ];
}

export function withoutHiddenExtensions(state: UiExtensionState, hidden: string[]): UiExtensionState {
  return {
    ...state,
    extensions: state.extensions.filter(
      (extension) => !isRecordPanelExtension(extension) || !hidden.includes(extension.id),
    ),
  };
}
