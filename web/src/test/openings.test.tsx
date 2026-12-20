import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import type { ApplicationsPage, Opening } from '@simuwork/core';
import { mockApi, nav, renderAt, session } from './harness';

const staff = () => session({ permissions: ['learners.manage'], navigation: nav('admin', 'admin.applications') });
const app = { id: 'a1', ref: 'A1B2C3', status: 'new', first_names: 'Thando', surname: 'Mokoena', id_type: 'sa_id', id_last4: '9087', phone: '+27821234567', email: null,
  programme: { code: 'technical-support', title: 'Technical Support' }, centre: null, start: null, highest_grade: null, heard_from: null, locale: 'en', note: null, learner_id: null,
  created_at: new Date().toISOString(), opening: { id: 'o1', title: 'IT Technical Support learnership 2027', project: 'MICT TS 2027' }, cv_shared: true };
const page = { data: [app], counts: { new: 1, contacted: 0, accepted: 0, waitlist: 0, declined: 0 }, classes: [], openings: [{ id: 'o1', title: 'IT Technical Support learnership 2027', status: 'open' }] } as unknown as ApplicationsPage;
const opening: Opening = { id: 'o1', slug: 'it-technical-support-learnership-2027', title: 'IT Technical Support learnership 2027', summary: null, requirements: null, seats: 25, closes_on: '2027-02-28',
  status: 'open', taking: true, programme: { code: 'technical-support', title: 'Technical Support' }, project: { id: 'p1', name: 'MICT TS 2027', seta: 'MICT SETA', type: 'learnership' },
  company: { id: 'c1', name: 'Vodacom' }, centre: null, applications: 1, new: 1, cv_shared: 1, path: '/openings/it-technical-support-learnership-2027', apply_path: '/apply?opening=it-technical-support-learnership-2027' };

describe('OB-7 learnership openings', () => {
  it('applications show their opening and CV consent, and filter by opening', async () => {
    const calls = mockApi({ '/applications': page }, staff());
    renderAt('/admin/applications');
    expect(await screen.findByText('IT Technical Support learnership 2027', { selector: 'span' })).toBeInTheDocument();
    expect(screen.getByText('CV shared with company')).toBeInTheDocument();
    fireEvent.change(screen.getByRole('combobox', { name: 'Show applicants for' }), { target: { value: 'o1' } });
    await waitFor(() => expect(calls.mock.calls.some(([u]) => String(u).includes('/applications?opening=o1'))).toBe(true));
  });

  it('lists openings with their apply link, and a new one names its SETA project and programme', async () => {
    const calls = mockApi({
      '/applications': page,
      '/openings': (init?: RequestInit) => (init?.method === 'POST' ? { data: opening } : { data: [opening], programmes: [{ id: 'g1', code: 'technical-support', title: 'Technical Support' }], centres: [],
        projects: [{ id: 'p1', name: 'MICT TS 2027', seta: 'MICT SETA', type: 'learnership', programme_ids: ['g1'], allowance_cents: 350000, companies: [{ id: 'c1', name: 'Vodacom' }] }] }),
    }, staff());
    renderAt('/admin/applications');
    fireEvent.click(await screen.findByRole('button', { name: 'Learnership openings' }));
    const drawer = await screen.findByRole('dialog', { name: 'Learnership openings' });
    expect(await within(drawer).findByText(/\/apply\?opening=it-technical-support-learnership-2027/)).toBeInTheDocument();
    expect(within(drawer).getByText('1 applicants · 1 new · 1 shared their CV')).toBeInTheDocument();
    fireEvent.click(within(drawer).getByRole('button', { name: 'New opening' }));
    fireEvent.change(within(drawer).getByRole('textbox', { name: 'Title' }), { target: { value: 'IT Technical Support learnership 2028' } });
    fireEvent.change(within(drawer).getByRole('combobox', { name: 'SETA project' }), { target: { value: 'p1' } });
    fireEvent.change(within(drawer).getByRole('combobox', { name: 'Programme' }), { target: { value: 'technical-support' } });
    fireEvent.change(within(drawer).getByRole('combobox', { name: 'Host company' }), { target: { value: 'c1' } });
    fireEvent.click(within(drawer).getByRole('button', { name: 'Save and open' }));
    await waitFor(() => {
      const post = calls.mock.calls.find(([u, i]) => String(u).endsWith('/openings') && (i as RequestInit | undefined)?.method === 'POST');
      expect(post && JSON.parse(String((post[1] as RequestInit).body))).toMatchObject({ title: 'IT Technical Support learnership 2028', programme: 'technical-support', project_id: 'p1', company_id: 'c1', status: 'open' });
    });
  });
});
