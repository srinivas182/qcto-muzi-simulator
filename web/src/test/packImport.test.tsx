import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';

const hq = () => session({ area: 'platform', tenant: null, permissions: ['programmes.view', 'programmes.manage', 'content.author', 'roles.manage_platform'], navigation: nav('hq.build') });
const programmes = { data: [{ code: 'technical-support', prefix: 'TS', title: 'Technical Support', family: 'x', summary: '', version: 3, published_at: null, counts: null, draft: null, status: 'active' }] };

/** 16 Dec 2026: a module pack is imported by the worker; the Build page follows it and keeps the result or the reason. */
describe('module pack import in the background', () => {
  it('shows the import running, and the page can be left', async () => {
    mockApi({ '/platform/programmes': programmes, '/platform/programmes/technical-support/module-pack': { data: { status: 'reading', file: 'ts.zip', at: '2027-02-10T09:00:00Z' } } }, hq());
    renderAt('/hq/build?p=technical-support');
    expect(await screen.findByText('Importing ts.zip in the background…')).toBeInTheDocument();
    expect(screen.getByText(/You can leave this page/)).toBeInTheDocument();
  });

  it('keeps the reason on screen when it failed', async () => {
    mockApi({ '/platform/programmes': programmes, '/platform/programmes/technical-support/module-pack': { data: { status: 'failed', file: 'ts.zip', message: 'The pack could not be read: bad zip', at: '2027-02-10T09:00:00Z' } } }, hq());
    renderAt('/hq/build?p=technical-support');
    expect(await screen.findByRole('alert')).toHaveTextContent('The import of ts.zip did not finish');
    expect(screen.getByRole('alert')).toHaveTextContent('bad zip');
  });

  it('shows the report when it is done', async () => {
    const report = { status: 'published', version: 4, kind: 'modules', saqa_id: null, launched: true, totals: { modules: 2, topics: 3, activities: 4, documents: 5, words: 1000, credits: 10 }, to_confirm: [], modules: [] };
    mockApi({ '/platform/programmes': programmes, '/platform/programmes/technical-support/module-pack': { data: { status: 'done', file: 'ts.zip', report, at: '2027-02-10T09:00:00Z' } } }, hq());
    renderAt('/hq/build?p=technical-support');
    expect(await screen.findByText('Imported and published as version 4.')).toBeInTheDocument();
  });

  it('U6-2: the Pack check shows each module\'s documents and adds one document to a module', async () => {
    const mod = (module: string, title: string, documents: Record<string, number>, tasks = 0, none = 0) => ({ module, title, outcomes: 4, tasks, none, documents, files: [] });
    const before = { modules: [mod('KM-03', 'Networking basics', { learner_guide: 1, workbook: 0, practical: 0, assessment: 1, memo: 1 }, 3, 1), mod('PM-03', 'Build a network', { learner_guide: 0, workbook: 0, practical: 1, assessment: 0, memo: 0 }), mod('WM-01', 'Work experience', { learner_guide: 0, workbook: 0, practical: 0, assessment: 0, memo: 0 })], other: [] };
    const calls = mockApi({ '/platform/programmes': programmes, '/platform/programmes/technical-support/pack-check': { data: before },
      '/platform/programmes/technical-support/sources': { data: { ...before, modules: [mod('KM-03', 'Networking basics', { learner_guide: 1, workbook: 1, practical: 0, assessment: 1, memo: 1 }), before.modules[1], before.modules[2]], added: { filename: 'KM-03 Workbook.docx', kind: 'workbook', module: 'KM-03' } } } }, hq());
    renderAt('/hq/build?p=technical-support');
    const card = await screen.findByLabelText('Pack check');
    expect(within(card).getByText(/1 module\(s\) are missing a document/)).toBeInTheDocument();
    const km = within(card).getByRole('row', { name: /KM-03/ });
    expect(within(km).getByRole('img', { name: 'Workbook: missing' })).toBeInTheDocument();
    expect(km).toHaveTextContent('3 of 4 outcomes');
    expect(within(card).getByRole('row', { name: /WM-01/ })).toHaveTextContent('Workplace logbook');
    fireEvent.click(within(km).getByRole('button', { name: 'Add a document' }));
    fireEvent.change(screen.getByLabelText('Add a document', { selector: 'input' }), { target: { files: [new File(['x'], 'KM-03 Workbook.docx')] } });
    expect(await screen.findByText(/Added KM-03 Workbook.docx to KM-03/)).toBeInTheDocument();
    await waitFor(() => expect(within(screen.getByRole('row', { name: /KM-03/ })).getByRole('img', { name: 'Workbook: found' })).toBeInTheDocument());
    const sent = calls.mock.calls.find(([u, i]) => String(u).endsWith('/sources') && (i as RequestInit)?.method === 'POST')![1] as RequestInit;
    expect((sent.body as FormData).get('module')).toBe('KM-03');
  });
});
