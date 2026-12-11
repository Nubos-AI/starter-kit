import type { ExtraColumnValues } from '@/shared/extra-columns/types/extraColumns';

export type RoleScopeValue = 'platform' | 'tenant' | 'team';

export type RoleAuthorityValue = 'super_admin' | 'scope_admin';

export type RoleFormMode = 'create' | 'edit';

export interface RoleOption {
  value: string;
  label: string;
}

export interface RolePayload {
  id: string;
  name: string;
  scope: RoleScopeValue;
  authority: RoleAuthorityValue | null;
  is_system: boolean;
  grants_subteam_visibility: boolean;
  extraColumns: ExtraColumnValues;
}

export interface RoleRow extends RolePayload {
  can_update: boolean;
  can_delete: boolean;
  delete_reason: string | null;
  user_count: number;
}

export interface RolePermissionItem {
  id: string;
  name: string;
}

export interface RolePermissionGroup {
  key: string;
  label: string;
  permissions: RolePermissionItem[];
}

export interface RolePermissionTab {
  key: string;
  label: string;
  type: 'direct' | 'dropdown';
  groups: RolePermissionGroup[];
}

export interface RoleFormPermissions {
  assigned: string[];
  tabs: RolePermissionTab[];
}
