import { mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import HoldToDeleteButton from './HoldToDeleteButton.vue';

vi.mock('@/shared/composables/useI18n', () => ({ useI18n: () => ({ t: (key: string) => key }) }));

describe('HoldToDeleteButton', () => {
  beforeEach(() => {
    vi.useFakeTimers();
  });

  afterEach(() => {
    vi.useRealTimers();
  });

  it('confirms once after two seconds of holding, also when the key keeps repeating', async () => {
    const wrapper = mount(HoldToDeleteButton);

    await wrapper.trigger('keydown', { key: 'Enter' });
    vi.advanceTimersByTime(1999);
    expect(wrapper.emitted('confirm')).toBeUndefined();

    vi.advanceTimersByTime(1);
    await wrapper.trigger('keydown', { key: 'Enter', repeat: true });
    vi.advanceTimersByTime(4000);
    expect(wrapper.emitted('confirm')).toHaveLength(1);
  });

  it('does not confirm on a plain click or when released early', () => {
    const wrapper = mount(HoldToDeleteButton);

    wrapper.element.dispatchEvent(new MouseEvent('pointerdown', { button: 0 }));
    vi.advanceTimersByTime(1500);
    wrapper.element.dispatchEvent(new MouseEvent('pointerup', { button: 0 }));
    wrapper.element.dispatchEvent(new MouseEvent('click', { detail: 1 }));
    vi.advanceTimersByTime(4000);

    expect(wrapper.emitted('confirm')).toBeUndefined();
  });
});
