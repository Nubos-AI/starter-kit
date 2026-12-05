export interface UiExtensionContribution {
  id: string;
  module: string;
  point: string;
  pointLabel: string;
  pointHint: string | null;
  area: string;
  label: string;
  order: number;
  isEnabled: boolean;
  position: number | null;
  roleIds: string[];
}

export interface UiExtensionArea {
  value: string;
  label: string;
}

export interface UiExtensionSettingDraft {
  extension_id: string;
  is_enabled: boolean;
  position: string;
  role_ids: string[];
}

export interface UiExtensionPointGroup {
  point: string;
  label: string;
  hint: string | null;
  entries: Array<{ index: number; contribution: UiExtensionContribution }>;
}

export interface UiExtensionAreaGroup {
  area: string;
  label: string;
  points: UiExtensionPointGroup[];
}
