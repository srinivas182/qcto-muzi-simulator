import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { Providers, createQueryClient } from '../app/Providers';
import { WorkplaceDrawer } from '../components/WorkplaceDrawer';
import { beforeEach, describe, expect, it } from 'vitest';
import type { LogbookView } from '@simuwork/core';
import { mockApi, nav, renderAt, session } from './harness';

beforeEach(() => localStorage.clear());

const learner = () => session({ permissions: ['learning.use'], navigation: nav('learn') });
const view: LogbookView = {
  workplace: { id: 'w1', employer: 'Khanya IT Repairs', site: 'Soweto', mentor_name: 'Thabo Mokoena', confirm_by: 'link', starts_on: '2027-03-01', ends_on: null },
  outcomes: [{ code: 'TS-1.1', statement: 'Set up a workstation safely' }, { code: 'TS-1.2', statement: 'Help a customer with a fault' }],
  summary: { days: 3, confirmed_days: 2, hours: 22, confirmed_hours: 15, min_days: 20, outcomes: {} },
  entries: [{ id: 'x1', client_id: 'c1', day: '2027-03-09', hours: 7, outcomes: ['TS-1.1'], note: null, photo: false, status: 'queried', mentor_note: 'You left at 12.', confirmed_at: null, confirmed_name: null }],
  late_days: 14,
};

describe('Workplace logbook', () => {
  it('checks in a day against the outcomes, and shows the mentor’s question', async () => {
    const calls = mockApi({ '/learn/enrolments/e1/logbook': (init?: RequestInit) => (init?.method === 'POST' ? { data: { ...view.entries[0], id: 'x2', status: 'submitted' } } : { data: view }) }, learner());
    renderAt('/learn/enrolments/e1/logbook');
    expect(await screen.findByText('Khanya IT Repairs · Soweto')).toBeInTheDocument();
    expect(screen.getByRole('progressbar', { name: 'days confirmed' })).toHaveAttribute('aria-valuenow', '2');
    expect(screen.getByText('Your mentor asks: You left at 12. Fix it and send the day again.')).toBeInTheDocument();
    const send = screen.getByRole('button', { name: 'Send check-in' });
    expect(send).toBeDisabled(); // pick at least one outcome
    fireEvent.click(screen.getByLabelText('Help a customer with a fault'));
    fireEvent.change(screen.getByLabelText('What you did (optional)'), { target: { value: 'Fixed a printer.' } });
    fireEvent.click(send);
    await waitFor(() => expect(calls.mock.calls.some(([, i]) => (i as RequestInit | undefined)?.method === 'POST')).toBe(true));
    const post = calls.mock.calls.find(([, i]) => (i as RequestInit | undefined)?.method === 'POST')!;
    expect(JSON.parse(String((post[1] as RequestInit).body))).toMatchObject({ hours: 8, outcomes: ['TS-1.2'], note: 'Fixed a printer.' });
  });

  it('with no signal the check-in waits on the phone and is sent later with the same id', async () => {
    let online = false;
    const calls = mockApi({ '/learn/enrolments/e1/logbook': (init?: RequestInit) => {
      if (init?.method !== 'POST') return { data: view };
      if (!online) throw new TypeError('Failed to fetch');
      return { data: { ...view.entries[0], id: 'x3' } };
    } }, learner());
    renderAt('/learn/enrolments/e1/logbook');
    fireEvent.click(await screen.findByLabelText('Set up a workstation safely'));
    fireEvent.click(screen.getByRole('button', { name: 'Send check-in' }));
    expect(await screen.findByText('1 check-ins are waiting on this device and will be sent when you are online.')).toBeInTheDocument();
    const id = (JSON.parse(localStorage.getItem('sw.logbook.e1')!) as { client_id: string }[])[0]!.client_id;
    online = true;
    window.dispatchEvent(new Event('online'));
    await waitFor(() => expect(localStorage.getItem('sw.logbook.e1')).toBe('[]'));
    const ids = calls.mock.calls.filter(([, i]) => (i as RequestInit | undefined)?.method === 'POST').map(([, i]) => JSON.parse(String((i as RequestInit).body)).client_id);
    expect(new Set(ids)).toEqual(new Set([id]));
  });
});

describe('Workplace mentor', () => {
  const day = { id: 'x1', client_id: 'c1', day: '2027-03-09', hours: 7, outcomes: ['TS-1.1'], note: 'Fixed a printer.', photo: false, status: 'submitted', mentor_note: null, confirmed_at: null, confirmed_name: null,
    learner: 'Sipho Ndlovu', employer: 'Khanya IT Repairs', outcome_labels: ['Set up a workstation safely'] };

  it('opens the link with a code to the phone, then confirms one day and queries another', async () => {
    const calls = mockApi({
      '/mentor/T0K3N': { data: { learner: 'Sipho Ndlovu', employer: 'Khanya IT Repairs', mentor_name: 'Thabo', phone_hint: '••• 101' } },
      '/mentor/T0K3N/code': { data: { sent: true } },
      '/mentor/T0K3N/verify': { data: { session: 'S3SS' } },
      '/mentor/T0K3N/days': (init?: RequestInit) => (init?.method === 'POST' ? { data: { confirmed: 1, queried: 1 } } : { data: { days: [day, { ...day, id: 'x2', day: '2027-03-10' }] } }),
    });
    renderAt('/m/T0K3N');
    expect(await screen.findByText('Workplace days of Sipho Ndlovu')).toBeInTheDocument();
    expect(screen.getByText(/we send a code to your phone \(••• 101\)/)).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Send me a code' }));
    fireEvent.change(await screen.findByLabelText('Code'), { target: { value: '123456' } });
    fireEvent.click(screen.getByRole('button', { name: 'Open' }));
    expect(await screen.findByText('2 days to check')).toBeInTheDocument();
    const days = await screen.findAllByRole('radiogroup');
    fireEvent.click(within(days[0]!).getByRole('radio', { name: 'Confirm' }));
    fireEvent.click(within(days[1]!).getByRole('radio', { name: 'Ask' }));
    expect(screen.getByRole('button', { name: 'Send (2)' })).toBeDisabled(); // say what is wrong
    fireEvent.change(screen.getByLabelText('What is not right?'), { target: { value: 'You left at 12.' } });
    fireEvent.click(screen.getByRole('button', { name: 'Send (2)' }));
    expect(await screen.findByText('Thank you. 1 confirmed, 1 sent back to the learner.')).toBeInTheDocument();
    const post = calls.mock.calls.find(([u, i]) => String(u).endsWith('/mentor/T0K3N/days') && (i as RequestInit).method === 'POST')!;
    expect((post[1] as RequestInit).headers).toMatchObject({ 'X-Mentor-Session': 'S3SS' });
    expect(JSON.parse(String((post[1] as RequestInit).body))).toEqual({ decisions: [{ id: 'x1', action: 'confirm', note: null }, { id: 'x2', action: 'query', note: 'You left at 12.' }] });
  });

  it('SF-4b: the mentor signs the Statement of Work Experience from the link', async () => {
    window.sessionStorage.setItem('sw.mentor.T0K3N', 'S3SS');
    const statement = { workplace_id: 'w1', learner: 'Sipho Ndlovu', employer: 'Khanya IT Repairs', confirmed_days: 12, confirmed_hours: 90, signed_at: null, signed_days: null };
    const calls = mockApi({
      '/mentor/T0K3N': { data: { learner: 'Sipho Ndlovu', employer: 'Khanya IT Repairs', mentor_name: 'Thabo', phone_hint: '••• 101' } },
      '/mentor/T0K3N/days': { data: { days: [], statements: [statement] } },
      '/mentor/T0K3N/statement': { data: { statements: [{ ...statement, signed_at: '2027-03-20T10:00:00Z', signed_days: 12 }] } },
    });
    renderAt('/m/T0K3N');
    const box = await screen.findByRole('region', { name: 'Statement of Work Experience' });
    expect(within(box).getByText(/12 days and 90 hours/)).toBeInTheDocument();
    fireEvent.change(within(box).getByLabelText('Type your full name to sign'), { target: { value: 'Thabo Mokoena' } });
    fireEvent.click(within(box).getByRole('button', { name: 'Sign the statement' }));
    expect(await within(box).findByText(/You signed on/)).toBeInTheDocument();
    const post = calls.mock.calls.find(([u, i]) => String(u).endsWith('/mentor/T0K3N/statement') && (i as RequestInit).method === 'POST')!;
    expect((post[1] as RequestInit).headers).toMatchObject({ 'X-Mentor-Session': 'S3SS' });
    expect(JSON.parse(String((post[1] as RequestInit).body))).toEqual({ name: 'Thabo Mokoena', location: 'unavailable' }) // 5c-S: the signing record (no GPS in the test browser);
    window.sessionStorage.clear();
  });

  it('an old link says to ask for a new one', async () => {
    mockApi({});
    renderAt('/m/OLD');
    expect(await screen.findByText(/This link has expired or was replaced/)).toBeInTheDocument();
  });

  it('a mentor with an account confirms all of their learners’ days', async () => {
    const calls = mockApi({ '/mentor-days': (init?: RequestInit) => (init?.method === 'POST' ? { data: { confirmed: 1, queried: 0 } } : { data: { days: [day] } }) },
      session({ permissions: ['attendance.confirm_workplace'], navigation: nav('mentor') }));
    renderAt('/mentor');
    expect(await screen.findByText('Sipho Ndlovu · Khanya IT Repairs')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Confirm all' }));
    fireEvent.click(screen.getByRole('button', { name: 'Send (1)' }));
    await waitFor(() => expect(calls.mock.calls.some(([, i]) => (i as RequestInit | undefined)?.method === 'POST')).toBe(true));
  });
});

describe('MENTOR-1 the mentor\'s email', () => {
  it('asks for the mentor\'s email, or the "no email" tick, and sends it with the placement', async () => {
    const sent: Record<string, unknown>[] = [];
    mockApi({
      '/enrolments/e1/logbook': { data: { ...view, workplace: null, entries: [] } },
      '/enrolments/e1/workplace': (i?: RequestInit) => { sent.push(JSON.parse(String(i?.body))); return { data: {} }; },
    });
    render(<Providers client={createQueryClient()}><WorkplaceDrawer enrolmentId="e1" learner="Lerato Dube" onClose={() => undefined} /></Providers>);
    fireEvent.change(await screen.findByLabelText('Mentor’s email'), { target: { value: 'johan@sample.example' } });
    fireEvent.click(screen.getByRole('button', { name: 'Save workplace' }));
    await waitFor(() => expect(sent).toHaveLength(1));
    expect(sent[0]).toMatchObject({ mentor_email: 'johan@sample.example', mentor_no_email: false });
    fireEvent.click(screen.getByLabelText(/This mentor has no email/));
    expect(screen.queryByLabelText('Mentor’s email')).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Save workplace' }));
    await waitFor(() => expect(sent).toHaveLength(2));
    expect(sent[1]).toMatchObject({ mentor_email: null, mentor_no_email: true });
  });
});
