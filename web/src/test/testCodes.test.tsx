import { fireEvent, screen, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';

beforeEach(() => localStorage.clear());

describe('OPS-1 sign-in codes', () => {
  it('HQ sees that test codes are on and turns them off from Settings, without server access', async () => {
    let on = true;
    const fetch = mockApi({
      '/platform/settings/test-codes': (init?: RequestInit) => {
        if (init?.method === 'PUT') on = Boolean(JSON.parse(String(init.body)).on);
        return { data: { server: true, on, changed: null } };
      },
    }, session({ area: 'platform', tenant: null, permissions: ['settings.manage'], navigation: nav('hq', 'hq.settings') }));
    renderAt('/hq/settings#codes');
    expect(await screen.findByRole('status')).toHaveTextContent('Test codes are on');
    fireEvent.click(screen.getByRole('switch', { name: 'Use test codes (for testing only)' }));
    await waitFor(() => expect(screen.getByRole('status')).toHaveTextContent('Real codes'));
    expect(fetch.mock.calls.some(([u, i]) => String(u).endsWith('/settings/test-codes') && (i as RequestInit | undefined)?.method === 'PUT')).toBe(true);
  });
});
