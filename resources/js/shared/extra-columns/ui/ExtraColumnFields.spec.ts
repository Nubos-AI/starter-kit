import { fireEvent, render, screen } from '@testing-library/vue';
import { describe, expect, it } from 'vitest';
import type { ExtraColumnDefinition } from '../types/extraColumns';
import ExtraColumnFields from './ExtraColumnFields.vue';

function definition(overrides: Partial<ExtraColumnDefinition>): ExtraColumnDefinition {
  return {
    key: 'cost_center',
    field_type: 'text_short',
    label: 'Kostenstelle',
    description: null,
    is_required: false,
    is_editable_when_locked: false,
    config: { options: [] },
    ...overrides,
  };
}

describe('ExtraColumnFields', () => {
  it('writes each entered value under its column key and shows the server error at its field', async () => {
    const { emitted } = render(ExtraColumnFields, {
      props: {
        definitions: [definition({}), definition({ key: 'is_reviewed', field_type: 'boolean', label: 'Geprüft' })],
        modelValue: { cost_center: null, is_reviewed: false },
        errors: { 'extra_columns.cost_center': 'Die Kostenstelle ist zu lang.' },
      },
    });

    await fireEvent.update(screen.getByLabelText('Kostenstelle'), 'KST-1');

    expect(emitted<[Record<string, unknown>]>()['update:modelValue']?.[0]?.[0]).toEqual({
      cost_center: 'KST-1',
      is_reviewed: false,
    });
    expect(screen.getByText('Die Kostenstelle ist zu lang.')).toBeTruthy();
  });
});
