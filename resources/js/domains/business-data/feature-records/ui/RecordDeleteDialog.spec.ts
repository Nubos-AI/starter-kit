import { fireEvent, render, screen, waitFor } from '@testing-library/vue';
import { describe, expect, it } from 'vitest';
import { defineComponent, h } from 'vue';
import { destroy } from '@/actions/App/Http/Controllers/Engine/RecordWriteController';
import type { RecordPayload } from '@/shared/business-data/types/records';
import { serveValidationError } from '@/shared/testing/msw';
import { setUrlDefaults } from '@/wayfinder';
import { useRecordDelete } from '../data/useRecordDelete';
import RecordDeleteDialog from './RecordDeleteDialog.vue';

setUrlDefaults({ activeTeam: 'nubos' });

const record: RecordPayload = {
  id: '01RECORD00000000000000001',
  objectTypeId: '01OBJECTTYPE0000000000001',
  ownerId: null,
  recordNumber: null,
  title: 'Muster GmbH',
  externalReferenceId: null,
  version: 1,
  data: {},
  createdAt: null,
  updatedAt: null,
};

const DeletionHost = defineComponent({
  setup() {
    const deletion = useRecordDelete(() => undefined);
    deletion.request(record);

    return () =>
      h(RecordDeleteDialog, {
        open: deletion.isOpen.value,
        description: record.title,
        pending: deletion.deleting.value,
        requiresReason: false,
        error: deletion.reasonError.value,
        deleteError: deletion.deleteError.value,
        reason: deletion.reason.value,
        'onUpdate:reason': (value: string) => {
          deletion.reason.value = value;
        },
        onConfirm: deletion.confirm,
        onCancel: deletion.cancel,
      });
  },
});

describe('deleting a record the server refuses', () => {
  it('shows the refusal in the dialog although no deletion reason is required', async () => {
    const refusal = 'Der Datensatz wird noch von einer offenen Rechnung verwendet.';
    const deletion = serveValidationError(destroy({ record: record.id }), { record: [refusal] });

    render(DeletionHost);

    const confirm = await waitFor(() => {
      const button = document.querySelector<HTMLElement>('[data-confirm-dialog-confirm]');

      if (button === null) {
        throw new Error('The confirm button is not rendered yet.');
      }

      return button;
    });

    await fireEvent.click(confirm);

    const message = await screen.findByText(refusal);

    expect(deletion.requests).toHaveLength(1);
    expect(message.closest('[data-record-delete-error]')).not.toBeNull();
  });
});
