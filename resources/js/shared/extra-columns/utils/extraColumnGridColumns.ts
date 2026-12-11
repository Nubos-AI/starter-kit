import type { ColDef, ValueFormatterParams } from 'ag-grid-community';
import type { DateInput } from '@/shared/lib/formatDate';
import type { ExtraColumnDefinition, ExtraColumnValues } from '../types/extraColumns';
import { formatExtraColumnValue } from './formatExtraColumnValue';

interface GridFormatters {
  t: (key: string) => string;
  n: (value: unknown, options?: Intl.NumberFormatOptions) => string;
  d: (value: DateInput, options?: Intl.DateTimeFormatOptions) => string;
}

export function extraColumnGridColumns<TRow>(
  definitions: ExtraColumnDefinition[],
  formatters: GridFormatters,
): ColDef<TRow>[] {
  return definitions.map((definition) => ({
    colId: `extra_columns.${definition.key}`,
    headerName: definition.label,
    valueGetter: (params) => valuesOf(params.data)?.[definition.key] ?? null,
    valueFormatter: (params: ValueFormatterParams<TRow>) =>
      formatExtraColumnValue(definition, params.value, formatters),
    type: definition.field_type === 'number' || definition.field_type === 'decimal' ? 'number' : undefined,
  }));
}

function valuesOf(row: unknown): ExtraColumnValues | undefined {
  if (typeof row !== 'object' || row === null || !('extraColumns' in row)) {
    return undefined;
  }

  return isValues(row.extraColumns) ? row.extraColumns : undefined;
}

function isValues(value: unknown): value is ExtraColumnValues {
  return typeof value === 'object' && value !== null && !Array.isArray(value);
}
