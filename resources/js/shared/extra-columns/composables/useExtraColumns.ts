import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import type { ComputedRef } from 'vue';
import type {
  ExtraColumnDefinition,
  ExtraColumnPayload,
  ExtraColumnScalar,
  ExtraColumnSurface,
  ExtraColumnValues,
} from '../types/extraColumns';

interface ExtraColumns {
  form: ComputedRef<ExtraColumnDefinition[]>;
  detail: ComputedRef<ExtraColumnDefinition[]>;
  list: ComputedRef<ExtraColumnDefinition[]>;
  editableWhenLocked: ComputedRef<ExtraColumnDefinition[]>;
  initialValues: (values: ExtraColumnValues | null | undefined) => ExtraColumnValues;
  payloadOf: (values: ExtraColumnValues, definitions?: ExtraColumnDefinition[]) => ExtraColumnPayload;
}

export function useExtraColumns(table: string): ExtraColumns {
  const page = usePage();

  function definitionsOn(surface: ExtraColumnSurface): ComputedRef<ExtraColumnDefinition[]> {
    return computed<ExtraColumnDefinition[]>(() => page.props.extraColumns?.[table]?.[surface] ?? []);
  }

  const form = definitionsOn('form');
  const detail = definitionsOn('detail');
  const list = definitionsOn('list');
  const editableWhenLocked = computed<ExtraColumnDefinition[]>(() =>
    form.value.filter((definition) => definition.is_editable_when_locked),
  );

  function initialValues(values: ExtraColumnValues | null | undefined): ExtraColumnValues {
    return Object.fromEntries(form.value.map((definition) => [definition.key, values?.[definition.key] ?? null]));
  }

  function payloadOf(values: ExtraColumnValues, definitions: ExtraColumnDefinition[] = form.value): ExtraColumnPayload {
    if (definitions.length === 0) {
      return {};
    }

    return {
      extra_columns: Object.fromEntries(
        definitions.map((definition) => {
          const value = values[definition.key];

          return [definition.key, isFormScalar(value) && value !== '' ? value : null];
        }),
      ),
    };
  }

  return { form, detail, list, editableWhenLocked, initialValues, payloadOf };
}

function isFormScalar(value: unknown): value is ExtraColumnScalar {
  return value === null || typeof value === 'string' || typeof value === 'number' || typeof value === 'boolean';
}
