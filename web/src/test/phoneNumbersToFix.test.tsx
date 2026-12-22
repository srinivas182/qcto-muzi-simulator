import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { beforeEach, describe, expect, it } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';

beforeEach(() => localStorage.clear());

describe('OPS-2 phone numbers to fix', () => {
  it('the academy fixes number formats at once and corrects a number that cannot be reached', async () => {
    let items = [
      { type: 'learner', id: 'l1', label: 'Learner', name: 'Thandiwe Test', phone: '0825550101', fix: '+27825550101' },
      { type: 'learner', id: 'l2', label: 'Learner', name: 'Priya Test', phone: '+913511765', fix: null },
    ];
    const fetch = mockApi({
      '/phone-check': () => ({ data: items }),
      '/phone-check/fix-formats': () => { items = items.filter((i) => i.fix === null); return { data: { fixed: 1, items } }; },
      '/phone-check/learner/l2': () => ({ data: { phone: '+919876543210' } }),
    }, session({ permissions: ['learners.manage'], navigation: nav('admin.phonecheck') }));
    renderAt('/admin/phonecheck');
    expect(await screen.findByText('1 written another way: fix them all at once')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Fix formats' }));
    await waitFor(() => expect(screen.queryByText('1 written another way: fix them all at once')).not.toBeInTheDocument());
    const row = screen.getByText('Priya Test').closest('li') as HTMLElement;
    fireEvent.change(within(row).getByLabelText('Correct number'), { target: { value: '+91 98765 43210' } });
    fireEvent.click(within(row).getByRole('button', { name: 'Save' }));
    await waitFor(() => expect(screen.getByText('Every phone number can be reached.')).toBeInTheDocument());
    expect(fetch.mock.calls.some(([u, i]) => String(u).endsWith('/phone-check/learner/l2') && (i as RequestInit | undefined)?.method === 'PUT')).toBe(true);
  });
});
