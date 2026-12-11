import { describe, expect, it } from 'vitest';
import { fireEvent, screen, waitFor } from '@testing-library/react';
import { mockApi, nav, renderAt, session } from './harness';

const data = {
  presenters: [
    { id: 'p1', name: 'Mr Dlamini', role_title: 'Senior trainer', status: 'active', consent_name: 'consent.pdf', consent_signed_on: '2027-02-01', consent_expires_on: '2028-01-31', withdrawn_reason: null, videos: { ready: 3, making: 0, failed: 0 }, programmes: ['g1'] },
    { id: 'p2', name: 'Ms Khumalo', role_title: null, status: 'pending', consent_name: 'k.pdf', consent_signed_on: '2027-02-02', consent_expires_on: null, withdrawn_reason: null, videos: { ready: 0, making: 0, failed: 0 }, programmes: [] },
  ],
  programmes: [{ id: 'g1', code: 'technical-support', title: 'Technical Support', presenter_id: 'p1', intros: 3, minutes: 2 }],
  max_videos: 80,
};

describe('Trainer presenters (A4)', () => {
  it('lists trainers, lets only ready ones present, and needs both consent confirmations', async () => {
    mockApi({ '/academy/presenters': { data } }, session({ permissions: ['academy.manage'], navigation: nav('admin', 'admin.presenters') }));
    renderAt('/admin/presenters');
    expect((await screen.findAllByText('Mr Dlamini')).length).toBeGreaterThan(0);
    expect(screen.getByText('Waiting for HQ')).toBeInTheDocument();
    const select = screen.getByRole('combobox', { name: 'Technical Support' });
    expect(select).toHaveValue('p1');
    expect(screen.queryByRole('option', { name: 'Ms Khumalo' })).not.toBeInTheDocument(); // not ready yet
    const add = screen.getByRole('button', { name: 'Add trainer' });
    fireEvent.change(screen.getByLabelText("Trainer's name"), { target: { value: 'Mr Zulu' } });
    fireEvent.change(screen.getByLabelText('Signed on'), { target: { value: '2027-02-03' } });
    expect(add).toBeDisabled();
    screen.getAllByRole('checkbox').forEach((c) => fireEvent.click(c));
    await waitFor(() => expect(add).toBeEnabled());
  });
});
