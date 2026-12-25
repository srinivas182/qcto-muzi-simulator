import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { LearnerItem } from '@simuwork/core';
import { mockApi, nav, renderAt, session } from './harness';

afterEach(() => vi.unstubAllGlobals());

const sipho: LearnerItem = {
  id: 'l1', first_names: 'Sipho', surname: 'Ndlovu', name: 'Sipho Ndlovu', phone: '+27825550101', email: 'sipho@example.com', id_type: 'sa_id', id_masked: '•••••••••9087',
  date_of_birth: '1980-01-01', gender: 'female', citizenship: 'sa', home_language: 'zu', qcto_learner_number: null, status: 'active', joined_at: null, created_at: '2027-01-01T00:00:00Z',
};
const admin = session({ permissions: ['learners.view', 'learners.manage'], navigation: nav('admin', 'admin.learners') });
const posted = (calls: ReturnType<typeof mockApi>, end: string) => calls.mock.calls.filter(([u, i]) => String(u).endsWith(end) && (i as RequestInit | undefined)?.method === 'POST');

/** OB-13: Varad's round 3 (24 Dec 2026). */
describe('OB-13 Varad round 3', () => {
  it('#4 #5 Add learner says what is wrong under each field and does not send', async () => {
    const calls = mockApi({ '/learners': { data: [sipho], counts: {} } }, admin);
    renderAt('/admin/learners?add=1');
    const dialog = await screen.findByRole('dialog');
    const id = within(dialog).getByLabelText('SA ID number');
    fireEvent.change(id, { target: { value: '123' } });
    fireEvent.blur(id);
    expect(await within(dialog).findByText('An SA ID number has 13 digits.')).toBeInTheDocument();
    fireEvent.change(within(dialog).getByLabelText('Email'), { target: { value: 'as23' } });
    fireEvent.blur(within(dialog).getByLabelText('Email'));
    expect(within(dialog).getByText('Enter an email address like name@example.com.')).toBeInTheDocument();
    fireEvent.change(within(dialog).getByLabelText('Mobile number'), { target: { value: '4568' } });
    fireEvent.blur(within(dialog).getByLabelText('Mobile number'));
    expect(within(dialog).getByText('Check the mobile number, e.g. 082 123 4567.')).toBeInTheDocument();
    fireEvent.submit(dialog.querySelector('form')!);
    expect(within(dialog).getByText("Type the learner's first names.")).toBeInTheDocument();
    expect(posted(calls, '/learners')).toHaveLength(0);
    // Passport: its own rule and hint, no future birth date, and a gender to choose.
    fireEvent.click(within(dialog).getByRole('radio', { name: 'Passport' }));
    expect(within(dialog).getByText('A passport number has 6 to 20 letters and digits.')).toBeInTheDocument();
    fireEvent.change(within(dialog).getByLabelText('Passport number'), { target: { value: 'a1234567' } });
    expect(within(dialog).getByText('6 to 20 letters and digits, as on the passport.')).toBeInTheDocument();
    expect(within(dialog).getByLabelText('Date of birth')).toHaveAttribute('max');
    expect(within(dialog).getByLabelText('Gender')).toBeInTheDocument();
  });

  it('#6 #12 #13 mobile and email have their own columns, ?add=1 leaves the address, and gender says it came from the ID', async () => {
    mockApi({ '/learners': { data: [sipho], counts: {} } }, admin);
    renderAt('/admin/learners?add=1');
    expect(await screen.findByRole('dialog')).toBeInTheDocument();
    await waitFor(() => expect(window.location.search).not.toContain('add=1'));
    fireEvent.click(screen.getByRole('button', { name: 'Cancel' }));
    expect(screen.getByRole('columnheader', { name: 'Mobile' })).toBeInTheDocument();
    expect(screen.getByRole('columnheader', { name: 'Email' })).toBeInTheDocument();
    expect(screen.getByText('082 555 0101')).toBeInTheDocument();
    expect(screen.getByText('sipho@example.com')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Sipho Ndlovu' }));
    expect(await screen.findByText('Female (from the SA ID number)')).toBeInTheDocument();
  });

  it('#10 #11 offers the Excel template whose ID column keeps every digit', async () => {
    mockApi({ '/learners': { data: [sipho], counts: {} } }, admin);
    renderAt('/admin/learners');
    fireEvent.click(await screen.findByRole('button', { name: /Import list/ }));
    expect(await screen.findByRole('link', { name: 'Download the Excel template' })).toHaveAttribute('href', '/learners-template.xlsx');
    expect(screen.getByRole('link', { name: 'or the CSV template' })).toBeInTheDocument();
  });

  it('#7 #8 the search box has a Close button instead of Esc', async () => {
    mockApi({ '/learners': { data: [sipho], counts: {} } }, admin);
    renderAt('/admin/learners');
    await screen.findByRole('columnheader', { name: 'Mobile' });
    fireEvent.click(screen.getByRole('button', { name: 'Search' }));
    const box = await screen.findByRole('dialog', { name: 'Search' });
    expect(within(box).queryByText('Esc')).not.toBeInTheDocument();
    fireEvent.click(within(box).getByRole('button', { name: 'Close' }));
    await waitFor(() => expect(screen.queryByRole('dialog', { name: 'Search' })).not.toBeInTheDocument());
  });

  it('#15 Invite staff says the email is not valid', async () => {
    mockApi({ '/team': { data: { staff: [], invited: [], roles: [{ key: 'facilitator', name: 'Facilitator' }], centres: [] } } },
      session({ permissions: ['staff.manage'], navigation: nav('admin', 'admin.team') }));
    renderAt('/admin/team');
    const invite = await screen.findByRole('button', { name: 'Invite staff' });
    await waitFor(() => expect(invite).toBeEnabled());
    fireEvent.click(invite);
    const email = await screen.findByLabelText('Email');
    fireEvent.change(email, { target: { value: 'rudra' } });
    fireEvent.blur(email);
    expect(screen.getByText('Enter an email address like name@example.com.')).toBeInTheDocument();
  });

  it('#14 New class: the end date cannot be before the start date', async () => {
    const calls = mockApi({ '/cohorts': { data: [] }, '/cohorts/options': { data: { centres: [{ id: 'ce1', name: 'Cape Academy' }], programmes: [{ id: 'p1', code: 'js', title: 'JavaScript Programmer', free_seats: 25 }], staff: [] } } },
      session({ permissions: ['classes.view', 'classes.manage'], navigation: nav('admin', 'admin.cohorts') }));
    renderAt('/admin/cohorts');
    fireEvent.click(await screen.findByRole('button', { name: /New class/ }));
    const start = await screen.findByLabelText('Start date');
    fireEvent.change(start, { target: { value: '2026-12-01' } });
    const end = screen.getByLabelText('End date (optional)');
    expect(end).toHaveAttribute('min', '2026-12-01');
    fireEvent.change(end, { target: { value: '2026-09-02' } });
    expect(screen.getByText('The end date cannot be before the start date.')).toBeInTheDocument();
    fireEvent.submit(end.closest('form')!);
    expect(posted(calls, '/cohorts')).toHaveLength(0);
  });
});
