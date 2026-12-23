export interface RetentionCategoryRow {
  key: string;
  modes: string[];
  ruleId: string | null;
  mode: string;
  retainDays: number | null;
  legalBasis: string | null;
  isEnabled: boolean;
  approvedAt: string | null;
  isActive: boolean;
}
