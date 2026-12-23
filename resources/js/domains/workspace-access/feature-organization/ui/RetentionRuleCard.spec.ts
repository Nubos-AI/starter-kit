import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import { reactive } from 'vue';
import { comboboxStubs } from '@/shared/testing/selectStubs';
import type { RetentionCategoryRow } from '../types';
import RetentionRuleCard from './RetentionRuleCard.vue';

const { post } = vi.hoisted(() => ({ post: vi.fn() }));

vi.mock('@inertiajs/vue3', async () => ({
  ...(await import('@/shared/testing/inertia')).inertiaStubs,
  useForm: <T extends object>(values: T) =>
    reactive({ ...values, errors: {}, processing: false, isDirty: false, put: vi.fn(), post }),
}));

const confirmDialogStub = {
  props: ['open'],
  emits: ['confirm'],
  template: '<div v-if="open" data-confirm-dialog><button data-confirm @click="$emit(\'confirm\')"></button></div>',
};

const pending: RetentionCategoryRow = {
  key: 'crm.bookings',
  modes: ['anonymize', 'delete'],
  ruleId: '01JRULE0000000000000000000',
  mode: 'anonymize',
  retainDays: 365,
  legalBasis: 'Art. 17 DSGVO',
  isEnabled: true,
  approvedAt: null,
  isActive: false,
};

function mountCard(category: RetentionCategoryRow, canUpdate = true) {
  return mount(RetentionRuleCard, {
    props: { category, canUpdate },
    global: { stubs: { ...comboboxStubs, ConfirmDialog: confirmDialogStub } },
  });
}

describe('RetentionRuleCard', () => {
  it('approves a saved rule only after the consequences were confirmed', async () => {
    const wrapper = mountCard(pending);

    expect(wrapper.find('[data-retention-status]').text()).toBe('Wartet auf Freigabe');

    await wrapper.find('[data-retention-approve]').trigger('click');

    expect(post).not.toHaveBeenCalled();

    await wrapper.find('[data-confirm]').trigger('click');

    expect(post).toHaveBeenCalledWith(
      expect.stringContaining('/engine/retention/01JRULE0000000000000000000/approve'),
      expect.anything(),
    );
  });

  it('offers no approval for an approved rule and no actions to a reader', () => {
    const approved = mountCard({ ...pending, approvedAt: '2027-01-10T09:00:00Z', isActive: true });
    const reader = mountCard(pending, false);

    expect(approved.find('[data-retention-status]').text()).toBe('Wirksam');
    expect(approved.find('[data-retention-approve]').exists()).toBe(false);
    expect(approved.find('[data-retention-approved]').exists()).toBe(true);
    expect(reader.find('[data-retention-approve]').exists()).toBe(false);
    expect(reader.find('[data-retention-save]').exists()).toBe(false);
  });
});
