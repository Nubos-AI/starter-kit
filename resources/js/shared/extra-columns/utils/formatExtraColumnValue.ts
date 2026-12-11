import type { DateInput } from '@/shared/lib/formatDate';
import { normalizeFieldOptions } from '@/shared/record-format/utils/fieldTypeCatalog';
import type { ExtraColumnDefinition } from '../types/extraColumns';

interface ExtraColumnFormatters {
  t: (key: string) => string;
  n: (value: unknown, options?: Intl.NumberFormatOptions) => string;
  d: (value: DateInput, options?: Intl.DateTimeFormatOptions) => string;
}

const DAY_FORMAT: Intl.DateTimeFormatOptions = { day: '2-digit', month: '2-digit', year: 'numeric' };
const DAY_TIME_FORMAT: Intl.DateTimeFormatOptions = { dateStyle: 'medium', timeStyle: 'short' };

export function formatExtraColumnValue(
  definition: ExtraColumnDefinition,
  value: unknown,
  { t, n, d }: ExtraColumnFormatters,
): string {
  if (value === null || value === undefined || value === '') {
    return '';
  }

  switch (definition.field_type) {
    case 'boolean':
      return t(value === true ? 'i18n.lib.record_format.boolean_true' : 'i18n.lib.record_format.boolean_false');
    case 'single_select':
      return (
        normalizeFieldOptions(definition.config?.options).find((option) => option.value === String(value))?.label ??
        String(value)
      );
    case 'number':
      return n(value, { maximumFractionDigits: 0 });
    case 'decimal':
      return n(value);
    case 'date':
      return typeof value === 'string' ? d(value, DAY_FORMAT) : String(value);
    case 'datetime':
      return typeof value === 'string' ? d(value, DAY_TIME_FORMAT) : String(value);
    default:
      return String(value);
  }
}
