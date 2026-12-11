import type { Component } from 'vue';
import { fieldInputType } from '@/shared/record-format/utils/fieldTypeCatalog';
import type { FieldType } from '@/shared/types/fields';
import BooleanField from '../ui/BooleanField.vue';
import NumberField from '../ui/NumberField.vue';
import SelectField from '../ui/SelectField.vue';
import TextareaField from '../ui/TextareaField.vue';
import TextField from '../ui/TextField.vue';

export interface FieldWidget {
  component: Component;
  inputType?: string;
}

const basicWidgetComponents: Partial<Record<FieldType, Component>> = {
  text_short: TextField,
  text_long: TextareaField,
  number: NumberField,
  decimal: NumberField,
  date: TextField,
  datetime: TextField,
  boolean: BooleanField,
  single_select: SelectField,
  email: TextField,
  phone: TextField,
  url: TextField,
};

const typedInputs: ReadonlyArray<FieldType> = ['text_short', 'date', 'datetime', 'email', 'phone', 'url'];

export function resolveBasicFieldWidget(type: FieldType): FieldWidget | null {
  const component = basicWidgetComponents[type];

  if (component === undefined) {
    return null;
  }

  return typedInputs.includes(type) ? { component, inputType: fieldInputType(type) } : { component };
}
