import type { Ref } from 'vue';
import { getCurrentScope, onScopeDispose, ref } from 'vue';
import { store as storeAction } from '@/actions/App/Http/Controllers/Notes/RecordNotesController';
import { useI18n } from '@/shared/composables/useI18n';
import { buildHeaders } from '@/shared/composables/useRequestHeaders';
import type { ExtraColumnValues } from '@/shared/extra-columns/types/extraColumns';
import { readBodyReason, readErrorBody, toFieldErrors } from '@/shared/lib/errorResponse';
import { asNullableText, labelledRefOf } from '@/shared/lib/guards';
import type { LabelledRef } from '@/shared/types/ui';

const REQUEST_TIMEOUT_MS = 15000;

const EMPTY_BODY_MESSAGE = 'i18n.composables.use_record_notes.empty_body';

const SAVE_ERROR_MESSAGE = 'i18n.composables.use_record_notes.save_error';

export type RecordNoteAuthorRef = LabelledRef;

export interface RecordNoteItem {
  id: string;
  body: string;
  author: RecordNoteAuthorRef | null;
  createdAt: string | null;
  updatedAt: string | null;
  extraColumns: ExtraColumnValues;
}

export interface UseRecordNotesReturn {
  saving: Ref<boolean>;
  error: Ref<string | null>;
  fieldErrors: Ref<Record<string, string>>;
  create: (recordId: string, body: string, extraColumns?: Record<string, unknown>) => Promise<RecordNoteItem | null>;
}

function isExtraColumnValues(value: unknown): value is ExtraColumnValues {
  return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function hasExtraColumnErrors(errors: Record<string, string>): boolean {
  return Object.keys(errors).some((key) => key.startsWith('extra_columns.'));
}

function normalizeItem(raw: unknown): RecordNoteItem {
  const source = (raw ?? {}) as Record<string, unknown>;

  return {
    id: String(source.id ?? ''),
    body: String(source.body ?? ''),
    author: labelledRefOf(source.author ?? null),
    createdAt: asNullableText(source.createdAt),
    updatedAt: asNullableText(source.updatedAt),
    extraColumns: isExtraColumnValues(source.extraColumns) ? source.extraColumns : {},
  };
}

export function useRecordNotes(): UseRecordNotesReturn {
  const { t } = useI18n();
  const saving = ref<boolean>(false);
  const error = ref<string | null>(null);
  const fieldErrors = ref<Record<string, string>>({});

  const controllers = new Set<AbortController>();

  const request = async (url: string, init: RequestInit): Promise<Response> => {
    const controller = new AbortController();
    controllers.add(controller);
    const timeout = setTimeout(() => controller.abort(), REQUEST_TIMEOUT_MS);

    try {
      return await fetch(url, {
        credentials: 'same-origin',
        headers: buildHeaders({ hasBody: true }),
        signal: controller.signal,
        ...init,
      });
    } finally {
      clearTimeout(timeout);
      controllers.delete(controller);
    }
  };

  const create = async (
    recordId: string,
    body: string,
    extraColumns: Record<string, unknown> = {},
  ): Promise<RecordNoteItem | null> => {
    const trimmed = body.trim();

    if (trimmed === '') {
      error.value = t(EMPTY_BODY_MESSAGE);

      return null;
    }

    saving.value = true;

    try {
      const response = await request(storeAction.url({ record: recordId }), {
        method: 'POST',
        body: JSON.stringify({ body: trimmed, ...extraColumns }),
      });

      const payload = (await response.json()) as { data?: unknown };

      if (!response.ok) {
        fieldErrors.value = toFieldErrors(readErrorBody(payload).errors);
        error.value = hasExtraColumnErrors(fieldErrors.value)
          ? (fieldErrors.value.body ?? null)
          : (readBodyReason(payload) ?? t(SAVE_ERROR_MESSAGE));

        return null;
      }

      error.value = null;
      fieldErrors.value = {};

      return payload.data === undefined || payload.data === null ? null : normalizeItem(payload.data);
    } catch {
      error.value = t(SAVE_ERROR_MESSAGE);

      return null;
    } finally {
      saving.value = false;
    }
  };

  if (getCurrentScope()) {
    onScopeDispose(() => {
      for (const controller of controllers) {
        controller.abort();
      }

      controllers.clear();
    });
  }

  return { saving, error, fieldErrors, create };
}
