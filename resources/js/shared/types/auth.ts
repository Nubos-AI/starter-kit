import type { PermissionMap } from '@/shared/types/permissions';
import type { RoleAuthorityValue } from '@/shared/types/roles';

export type User = {
  id: string;
  salutation: string;
  first_name: string;
  last_name: string;
  name: string;
  email: string;
  avatar?: string;
  email_verified_at: string | null;
  two_factor_enabled?: boolean;
  created_at: string;
  updated_at: string;
  [key: string]: unknown;
};

export type UserIdentity = Pick<User, 'name' | 'email'> & {
  avatar?: string;
};

export type Auth = {
  user: User;
  can: PermissionMap;
  authority: RoleAuthorityValue | null;
};

/* @chisel-passkeys */
export type Passkey = {
  id: number;
  name: string;
  authenticator: string | null;
  created_at_diff: string;
  last_used_at_diff: string | null;
};
/* @end-chisel-passkeys */

export type TwoFactorConfigContent = {
  title: string;
  description: string;
  buttonText: string;
};
