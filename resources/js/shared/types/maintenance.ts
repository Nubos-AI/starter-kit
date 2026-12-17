import type { ExtraColumnValues } from '@/shared/extra-columns/types/extraColumns';

export interface MaintenanceState {
  tenantName: string;
  since: string;
  reason: string;
}

export interface MaintenanceLockDetails {
  id: string;
  reason: string;
  reasonLabel: string;
  note: string | null;
  acquiredAt: string;
  acquiredByName?: string | null;
  extraColumns?: ExtraColumnValues;
}
