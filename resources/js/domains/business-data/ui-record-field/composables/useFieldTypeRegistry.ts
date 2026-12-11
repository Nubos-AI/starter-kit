import type { Component } from 'vue';
import NumberField from '@/shared/fields/ui/NumberField.vue';
import { resolveBasicFieldWidget } from '@/shared/fields/utils/basicFieldWidgets';
import type { FieldWidget } from '@/shared/fields/utils/basicFieldWidgets';
import { filterOperatorsFor } from '@/shared/record-format/utils/fieldTypeCatalog';
import type { FieldType } from '@/shared/types/fields';
import ComputedField from '../ui/ComputedField.vue';
import MultiSelectField from '../ui/MultiSelectField.vue';

export type { FieldWidget };

const recordWidgetComponents: Partial<Record<FieldType, Component>> = {
  money: NumberField,
  multi_select: MultiSelectField,
  computed: ComputedField,
  rollup: ComputedField,
};

export function useFieldTypeRegistry() {
  function resolveWidget(type: FieldType): FieldWidget | null {
    const component = recordWidgetComponents[type];

    if (component !== undefined) {
      return { component };
    }

    return resolveBasicFieldWidget(type);
  }

  return { resolveWidget, filterOperatorsFor };
}
