import type { ExtraColumnValues } from '@/shared/extra-columns/types/extraColumns';
import type { RolePayload } from '@/shared/types/roles';

export interface RolePermission {
  id: string;
  name: string;
  group: string | null;
}

export interface AssignableRole extends RolePayload {
  can_assign: boolean;
  permissions?: RolePermission[];
}

export interface UserRow {
  status_url?: string;
  id: string;
  name: string;
  email: string;
  status: string;
  role_ids: string[];
  is_escalated: boolean;
  can_update: boolean;
  can_delete: boolean;
  delete_reason: string | null;
  can_block: boolean;
  block_reason: string | null;
  can_resend_invitation: boolean;
  extraColumns: ExtraColumnValues;
}

export interface TeamRoleAssignment {
  role_id: string;
  team_id: string;
}

export interface TeamRoleDraft {
  role_id: string | null;
  team_id: string | null;
}

export interface UserFormPayload {
  id: string;
  salutation: string;
  first_name: string | null;
  last_name: string | null;
  locale: string | null;
  email: string;
  pending_email: string | null;
  role_ids: string[];
  team_roles: TeamRoleAssignment[];
  team_ids: string[];
  denied_permission_ids: string[];
  status: string;
  can_update_password: boolean;
  can_manage_access: boolean;
  extraColumns: ExtraColumnValues;
}

export interface SalutationOption {
  value: string;
  label: string;
}
