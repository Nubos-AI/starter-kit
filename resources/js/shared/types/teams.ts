import type { ExtraColumnValues } from '@/shared/extra-columns/types/extraColumns';

export interface TeamTreeNode {
  id: string;
  name: string;
  slug: string;
  parentTeamId: string | null;
  depth: number;
  descendantTeamIds: string[];
  can_update: boolean;
  update_reason: string | null;
  can_reparent: boolean;
  reparent_reason: string | null;
  can_delete: boolean;
  delete_reason: string | null;
  extraColumns: ExtraColumnValues;
}

export interface TeamSummary {
  id: string;
  slug?: string;
  name: string;
}
