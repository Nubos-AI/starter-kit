import { render } from '@testing-library/vue';
import { describe, expect, it, vi } from 'vitest';
import Login from './Login.vue';

vi.mock('@inertiajs/vue3', async () => ({
  ...(await import('@/shared/testing/inertia')).inertiaStubs,
  setLayoutProps: vi.fn(),
  Form: {
    name: 'InertiaFormStub',
    props: ['action', 'method', 'resetOnSuccess'],
    template: '<form :action="action"><slot :errors="{}" :processing="false" /></form>',
  },
  router: { delete: vi.fn() },
}));

function renderLogin(
  identity: { email: string; singleSignOn: 'microsoft' | 'generic' | null } | null,
  ssoError: string | null = null,
) {
  return render(Login, {
    props: { canResetPassword: true, identity, ssoError },
    global: { stubs: { PasskeyVerify: { template: '<div data-passkey />' } } },
  });
}

describe('auth/Login', () => {
  it('asks only for the email address first and offers the passkey', () => {
    const { container } = renderLogin(null);

    expect(container.querySelector('[data-login-step="email"]')).not.toBeNull();
    expect(container.querySelector('#password')).toBeNull();
    expect(container.querySelector('[data-sso-start]')).toBeNull();
    expect(container.querySelector('[data-passkey]')).not.toBeNull();
  });

  it('offers single sign-on and the password side by side for a domain with single sign-on', () => {
    const { container } = renderLogin({ email: 'person@company.test', singleSignOn: 'microsoft' });

    expect(container.querySelector('[data-sso-start]')).not.toBeNull();
    expect(container.querySelector('#password')).not.toBeNull();
    expect(container.querySelectorAll<HTMLInputElement>('input[type="hidden"][name="email"]')).toHaveLength(2);
    expect(container.querySelector('[data-passkey]')).toBeNull();
  });

  it('asks only for the password for a domain without single sign-on', () => {
    const { container } = renderLogin({ email: 'kunde@example.de', singleSignOn: null });

    expect(container.querySelector('[data-sso-start]')).toBeNull();
    expect(container.querySelector('#password')).not.toBeNull();
    expect(container.querySelector('[data-login-back]')).not.toBeNull();
  });

  it('shows a failed single sign-on even when the session no longer knows the email address', () => {
    const { container } = renderLogin(null, 'Session expired');

    expect(container.querySelector('[data-login-step="email"]')).not.toBeNull();
    expect(container.querySelector('[data-sso-error]')?.textContent).toContain('Session expired');
  });
});
