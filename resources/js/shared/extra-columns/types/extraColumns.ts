import type { FieldDefinition } from '@/shared/types/fields';

export const ExtraColumnSurfaces = {
  Form: 'form',
  Detail: 'detail',
  List: 'list',
} as const;

export type ExtraColumnSurface = (typeof ExtraColumnSurfaces)[keyof typeof ExtraColumnSurfaces];

export interface ExtraColumnDefinition extends FieldDefinition {
  is_editable_when_locked: boolean;
}

export type ExtraColumnValues = Record<string, unknown>;

export type ExtraColumnScalar = string | number | boolean | null;

export type ExtraColumnPayload = { extra_columns?: Record<string, ExtraColumnScalar> };

export type ExtraColumnCatalogue = Record<string, Record<ExtraColumnSurface, ExtraColumnDefinition[]>>;
