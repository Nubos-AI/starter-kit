import type { SourceLink } from '@/shared/business-data/types/links';
import type { ExtraColumnValues } from '@/shared/extra-columns/types/extraColumns';

export interface ActivityOption {
  id: string;
  name: string;
}

export interface RecordActivityItem {
  id: string;
  recordId: string | null;
  sourceType: string | null;
  sourceId: string | null;
  subject: string;
  occurredAt: string;
  result: string | null;
  activityTypeId: string | null;
  assigneeId: string | null;
  typeName: string | null;
  assigneeName: string | null;
  links: SourceLink[];
  extraColumns?: ExtraColumnValues;
}

export interface ActivityListResponse {
  data: RecordActivityItem[];
  activityTypes: ActivityOption[];
  assignees: ActivityOption[];
  canManage: boolean;
  meta: { current_page: number; last_page: number };
}
