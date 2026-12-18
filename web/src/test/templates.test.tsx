import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';

const v = (n: number, starter = false, published = true) => ({ id: `v${n}`, number: n, file_name: `form-v${n}.docx`, file_type: 'docx', note: null, starts_on: '2026-12-18', required_change: false, is_starter: starter, published_at: published ? '2026-12-18T10:00:00Z' : null });
const tpl = (o: Record<string, unknown>) => ({ id: 't1', kind: 'learnership_agreement', title: 'Learnership agreement', body: null, route: null, status: 'published', official: true, mine: true, based_on_id: null, starter: true, live: v(1, true), draft: null, versions: [v(1, true)], suggestion: null, ...o });

/** U7-1a: HQ replaces starters with official forms and answers suggestions; a provider copies, uploads and suggests. */
describe('U7-1a document templates', () => {
  it('HQ sees which forms still use the starter, publishes a new version and accepts a provider suggestion', async () => {
    const hq = session({ area: 'platform', tenant: null, permissions: ['templates.manage'], navigation: nav('hq.templates') });
    const calls = mockApi({ '/platform/templates': { data: {
      templates: [tpl({ draft: v(2, false, false), versions: [v(2, false, false), v(1, true)] }), tpl({ id: 't2', kind: 'appeal', title: 'Appeal', starter: false, live: v(3) })],
      suggestions: [tpl({ id: 's1', official: false, mine: false, title: 'MICT agreement 2027', body: 'MICT SETA', starter: false, suggestion: { status: 'pending', note: 'MICT sent this on 17 Dec', at: null, provider: 'Julocode' } })],
      kinds: { official: ['learnership_agreement', 'appeal'], provider: [] } } },
    '/platform/templates/t1/versions/v2/publish': { data: {} }, '/platform/templates/s1/accept': { data: {} } }, hq);
    renderAt('/hq/templates');
    expect(await screen.findByLabelText('Waiting for 1 official forms')).toHaveTextContent('Learnership agreement');
    const row = screen.getByRole('listitem', { name: 'Learnership agreement' });
    expect(row).toHaveTextContent('Version 2 ready to publish (form-v2.docx)');
    fireEvent.click(within(row).getByLabelText('Classes already running must move to it'));
    fireEvent.click(within(row).getByRole('button', { name: 'Publish' }));
    await waitFor(() => expect(calls.mock.calls.some(([u]) => String(u).endsWith('/publish'))).toBe(true));
    const init = calls.mock.calls.find(([u]) => String(u).endsWith('/publish'))![1] as RequestInit;
    expect(JSON.parse(String(init.body))).toEqual({ required_change: true });
    expect(screen.getByRole('listitem', { name: 'Appeal' })).toHaveTextContent('Live v3');
    const s = screen.getByLabelText('Suggested by providers');
    expect(s).toHaveTextContent('From Julocode — MICT sent this on 17 Dec');
    fireEvent.click(within(s).getByRole('button', { name: 'Accept' }));
    await waitFor(() => expect(calls.mock.calls.some(([u]) => String(u).endsWith('/s1/accept'))).toBe(true));
  });

  it('a provider copies an official form and suggests its own newer SETA form to HQ', async () => {
    const tp = session({ permissions: ['documents.manage'], navigation: nav('admin.documents') });
    const calls = mockApi({ '/templates': { data: {
      templates: [tpl({ mine: false }), tpl({ id: 'o1', official: false, title: 'MICT agreement 2027', body: 'MICT SETA', starter: false, live: v(1) }), tpl({ id: 'o2', official: false, kind: 'policy', title: 'Assessment policy', starter: false, live: v(1) })],
      suggestions: [], kinds: { official: ['learnership_agreement'], provider: ['policy'] } } },
    '/templates/t1/copy': { data: {} }, '/templates/o1/suggest': { data: {} } }, tp);
    renderAt('/admin/documents');
    const official = await screen.findByRole('listitem', { name: 'Learnership agreement' });
    expect(within(official).queryByRole('button', { name: 'Upload official form' })).not.toBeInTheDocument(); // HQ changes official forms
    fireEvent.click(within(official).getByRole('button', { name: 'Copy to adapt' }));
    await waitFor(() => expect(calls.mock.calls.some(([u]) => String(u).endsWith('/t1/copy'))).toBe(true));
    expect(within(screen.getByRole('listitem', { name: 'Assessment policy' })).queryByRole('button', { name: 'Suggest to HQ' })).not.toBeInTheDocument();
    fireEvent.click(within(screen.getByRole('listitem', { name: 'MICT agreement 2027' })).getByRole('button', { name: 'Suggest to HQ' }));
    await waitFor(() => expect(calls.mock.calls.some(([u]) => String(u).endsWith('/o1/suggest'))).toBe(true));
  });
});
