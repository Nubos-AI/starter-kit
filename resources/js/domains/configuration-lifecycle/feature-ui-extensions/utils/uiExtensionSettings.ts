import type {
  UiExtensionArea,
  UiExtensionAreaGroup,
  UiExtensionContribution,
  UiExtensionPointGroup,
  UiExtensionSettingDraft,
} from '../types/uiExtensions';

export function draftsOf(contributions: UiExtensionContribution[]): UiExtensionSettingDraft[] {
  return contributions.map((contribution) => ({
    extension_id: contribution.id,
    is_enabled: contribution.isEnabled,
    position: contribution.position === null ? '' : String(contribution.position),
    role_ids: [...contribution.roleIds],
  }));
}

export function groupByArea(
  contributions: UiExtensionContribution[],
  areas: UiExtensionArea[],
): UiExtensionAreaGroup[] {
  const points = new Map<string, UiExtensionPointGroup & { area: string }>();

  contributions.forEach((contribution, index) => {
    const group = points.get(contribution.point) ?? {
      area: contribution.area,
      point: contribution.point,
      label: contribution.pointLabel,
      hint: contribution.pointHint,
      entries: [],
    };

    group.entries.push({ index, contribution });
    points.set(contribution.point, group);
  });

  const known = new Set(areas.map((area) => area.value));
  const fallback = areas.at(-1)?.value ?? '';

  return areas
    .map((area) => ({
      area: area.value,
      label: area.label,
      points: [...points.values()]
        .filter((group) => (known.has(group.area) ? group.area : fallback) === area.value)
        .sort((first, second) => first.label.localeCompare(second.label))
        .map(({ point, label, hint, entries }) => ({ point, label, hint, entries })),
    }))
    .filter((group) => group.points.length > 0);
}

export function settingsPayload(drafts: UiExtensionSettingDraft[]): Array<{
  extension_id: string;
  is_enabled: boolean;
  position: number | null;
  role_ids: string[];
}> {
  return drafts.map((draft) => ({
    extension_id: draft.extension_id,
    is_enabled: draft.is_enabled,
    position: draft.position.trim() === '' ? null : Number(draft.position),
    role_ids: draft.role_ids,
  }));
}
