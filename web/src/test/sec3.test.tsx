import { fireEvent, screen, waitFor } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';

const json = (body: unknown, status = 200) => new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });

describe('SEC-3 "Confirm it\'s you" before a risky action', () => {
  it('asks for the password, then sends the same change again by itself', async () => {
    let puts = 0;
    const confirms: unknown[] = [];
    mockApi({
      '/platform/settings/ai': (init?: RequestInit) => {
        if (init?.method !== 'PUT') return { data: { configured: false, source: null, last4: null, model: 'm', saved: null } };
        puts++;
        return puts === 1 ? json({ message: "Confirm it's you to continue.", code: 'confirm_needed', methods: ['password', 'phone'] }, 428)
          : { data: { configured: true, source: 'settings', last4: 'XyZ9', model: 'm', saved: null } };
      },
      '/auth/confirm': (init?: RequestInit) => {
        const b = JSON.parse(String(init?.body)) as { secret: string };
        confirms.push(b);
        return b.secret === 'right-one' ? { data: {} } : json({ message: 'x', errors: { secret: ['That password is not right.'] } }, 422);
      },
    }, session({ area: 'platform', tenant: null, permissions: ['settings.manage'], navigation: nav('hq', 'hq.settings') }));
    renderAt('/hq/settings');
    await screen.findByText('Not set up');
    fireEvent.change(screen.getByLabelText('API key'), { target: { value: 'sk-ant-api03-secretsecretXyZ9' } });
    fireEvent.click(screen.getByRole('button', { name: 'Save' }));
    expect(await screen.findByText("Confirm it's you")).toBeInTheDocument();
    expect(screen.getByRole('radio', { name: 'Code to my phone' })).toBeInTheDocument();
    fireEvent.change(screen.getByLabelText('Your password'), { target: { value: 'wrong' } });
    fireEvent.click(screen.getByRole('button', { name: 'Confirm' }));
    expect(await screen.findByText('That password is not right.')).toBeInTheDocument();
    fireEvent.change(screen.getByLabelText('Your password'), { target: { value: 'right-one' } });
    fireEvent.click(screen.getByRole('button', { name: 'Confirm' }));
    expect(await screen.findByText('Connected')).toBeInTheDocument();
    await waitFor(() => expect(puts).toBe(2));
    expect(confirms).toEqual([{ method: 'password', secret: 'wrong' }, { method: 'password', secret: 'right-one' }]);
  });
});
