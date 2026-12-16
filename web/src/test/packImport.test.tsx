import { screen } from '@testing-library/react';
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
});
