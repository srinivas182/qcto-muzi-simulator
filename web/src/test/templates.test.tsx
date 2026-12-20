import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';

const v = (n: number, starter = false, published = true, confirmed = true) => ({ id: `v${n}`, number: n, file_name: `form-v${n}.docx`, file_type: 'docx', note: null, starts_on: '2026-12-18', required_change: false, is_starter: starter, published_at: published ? '2026-12-18T10:00:00Z' : null, fields_confirmed: confirmed });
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

  it('OB-3: a template is previewed on the page, filled for a sample learner, and can be downloaded', async () => {
    vi.stubGlobal('URL', Object.assign(URL, { createObjectURL: () => 'blob:sample', revokeObjectURL: () => undefined }));
    const hq = session({ area: 'platform', tenant: null, permissions: ['templates.manage'], navigation: nav('hq.templates') });
    const calls = mockApi({ '/platform/templates': { data: { templates: [tpl({})], suggestions: [], kinds: { official: ['learnership_agreement'], provider: [] } } },
      '/platform/templates/t1/versions/v1/preview': { ok: true } }, hq);
    renderAt('/hq/templates');
    const row = await screen.findByRole('listitem', { name: 'Learnership agreement' });
    fireEvent.click(within(row).getByRole('button', { name: 'Preview' }));
    const frame = await screen.findByTitle('Learnership agreement');
    expect(frame).toHaveAttribute('src', 'blob:sample');
    expect(calls.mock.calls.some(([u]) => String(u).endsWith('/versions/v1/preview'))).toBe(true);
    expect(screen.getByRole('link', { name: 'Download PDF' })).toHaveAttribute('download', 'sample-learnership_agreement-v1.pdf');
    vi.unstubAllGlobals();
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

  it('U7-1b: publishing waits until the fields are checked; accepting all suggestions confirms them', async () => {
    const hq = session({ area: 'platform', tenant: null, permissions: ['templates.manage'], navigation: nav('hq.templates') });
    const fields = { fields: [
      { id: 'f1', position: 0, label: 'Surname', kind: 'text', source: 'learner.surname', source_label: 'Learner surname', suggested: 'learner.surname', required: true, locked: false },
      { id: 'f2', position: 1, label: 'SDL Number', kind: 'text', source: null, source_label: null, suggested: 'employer.sdl_number', required: true, locked: false },
    ], confirmed: false, published: false, editable: true, dictionary: [{ key: 'learner.surname', label: 'Learner surname' }, { key: 'employer.sdl_number', label: 'Employer SDL number' }] };
    const calls = mockApi({ '/platform/templates': { data: { templates: [tpl({ draft: v(2, false, false, false), versions: [v(2, false, false, false), v(1, true)] })], suggestions: [], kinds: { official: ['learnership_agreement'], provider: [] } } },
      '/platform/templates/t1/versions/v2/fields': (init?: RequestInit) => ({ data: init?.method === 'PUT' ? { ...fields, confirmed: true } : fields }) }, hq);
    renderAt('/hq/templates');
    const row = await screen.findByRole('listitem', { name: 'Learnership agreement' });
    expect(within(row).getByRole('button', { name: 'Publish' })).toBeDisabled();
    fireEvent.click(within(row).getByRole('button', { name: 'Check fields' }));
    expect(await screen.findByText('2 fields found; 1 are typed in when the document is made.')).toBeInTheDocument();
    expect(screen.getByText('Suggested: Employer SDL number')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Accept all suggestions' }));
    await waitFor(() => expect(calls.mock.calls.some(([u, i]) => String(u).endsWith('/fields') && (i as RequestInit | undefined)?.method === 'PUT')).toBe(true));
    const put = calls.mock.calls.find(([u, i]) => String(u).endsWith('/fields') && (i as RequestInit | undefined)?.method === 'PUT')![1] as RequestInit;
    expect(JSON.parse(String(put.body))).toEqual({ fields: [{ id: 'f1', source: 'learner.surname', required: true }, { id: 'f2', source: 'employer.sdl_number', required: true }], add: [] });
  });

  it('SF-3d: a tick box shows the option it stands for, which HQ can change', async () => {
    const hq = session({ area: 'platform', tenant: null, permissions: ['templates.manage'], navigation: nav('hq.templates') });
    const fields = { fields: [
      { id: 'f1', position: 0, label: 'Gender: Female', kind: 'tick', source: 'learner.gender', source_label: 'Learner gender', suggested: 'learner.gender', required: false, locked: false, match: 'Female' },
      { id: 'f2', position: 1, label: 'Citizenship: Other', kind: 'tick', source: 'learner.citizenship', source_label: 'Learner citizenship', suggested: 'learner.citizenship', required: false, locked: false, match: 'Other' },
    ], confirmed: false, published: false, editable: true, dictionary: [{ key: 'learner.gender', label: 'Learner gender' }, { key: 'learner.citizenship', label: 'Learner citizenship' }] };
    const calls = mockApi({ '/platform/templates': { data: { templates: [tpl({ kind: 'enrolment_form', title: 'Learner enrolment form', draft: v(2, false, false, false), versions: [v(2, false, false, false), v(1, true)] })], suggestions: [], kinds: { official: ['enrolment_form'], provider: [] } } },
      '/platform/templates/t1/versions/v2/fields': (init?: RequestInit) => ({ data: init?.method === 'PUT' ? { ...fields, confirmed: true } : fields }) }, hq);
    renderAt('/hq/templates');
    fireEvent.click(within(await screen.findByRole('listitem', { name: 'Learner enrolment form' })).getByRole('button', { name: 'Check fields' }));
    const other = await screen.findByLabelText('Ticked when the value is: Citizenship: Other');
    expect(screen.getAllByText('Tick box')).toHaveLength(2);
    fireEvent.change(other, { target: { value: 'Permanent resident' } });
    fireEvent.click(screen.getByRole('button', { name: 'Save fields' }));
    await waitFor(() => expect(calls.mock.calls.some(([u, i]) => String(u).endsWith('/fields') && (i as RequestInit | undefined)?.method === 'PUT')).toBe(true));
    const body = JSON.parse(String((calls.mock.calls.find(([u, i]) => String(u).endsWith('/fields') && (i as RequestInit | undefined)?.method === 'PUT')![1] as RequestInit).body));
    expect(body.fields).toEqual([{ id: 'f1', source: 'learner.gender', required: false, match: 'Female' }, { id: 'f2', source: 'learner.citizenship', required: false, match: 'Permanent resident' }]);
  });

  it('SF-3d: a register shows its columns and what fills each one', async () => {
    const hq = session({ area: 'platform', tenant: null, permissions: ['templates.manage'], navigation: nav('hq.templates') });
    const fields = { fields: [
      { id: 'g1', position: 0, label: 'Register (page 1): INITIALS AND SURNAME, GENDER, SIGNATURE', kind: 'grid', source: null, source_label: null, suggested: null, required: false, locked: false, rows: 8,
        cols: [{ label: 'INITIALS AND SURNAME', source: 'row.initials_surname' }, { label: 'GENDER', source: 'row.gender' }, { label: 'SIGNATURE', source: null }] },
    ], confirmed: false, published: false, editable: true, dictionary: [], row_dictionary: [{ key: 'row.initials_surname', label: 'Initials and surname' }, { key: 'row.gender', label: 'Gender' }, { key: 'row.phone', label: 'Phone' }] };
    const calls = mockApi({ '/platform/templates': { data: { templates: [tpl({ kind: 'attendance_register', title: 'Attendance register', draft: v(2, false, false, false), versions: [v(2, false, false, false), v(1, true)] })], suggestions: [], kinds: { official: ['attendance_register'], provider: [] } } },
      '/platform/templates/t1/versions/v2/fields': (init?: RequestInit) => ({ data: init?.method === 'PUT' ? { ...fields, confirmed: true } : fields }) }, hq);
    renderAt('/hq/templates');
    fireEvent.click(within(await screen.findByRole('listitem', { name: 'Attendance register' })).getByRole('button', { name: 'Check fields' }));
    expect(await screen.findByText(/8 rows printed/)).toBeInTheDocument();
    expect(screen.getByLabelText('Column SIGNATURE')).toHaveValue('');
    fireEvent.change(screen.getByLabelText('Column GENDER'), { target: { value: 'row.phone' } });
    fireEvent.click(screen.getByRole('button', { name: 'Save fields' }));
    await waitFor(() => expect(calls.mock.calls.some(([u, i]) => String(u).endsWith('/fields') && (i as RequestInit | undefined)?.method === 'PUT')).toBe(true));
    const body = JSON.parse(String((calls.mock.calls.find(([u, i]) => String(u).endsWith('/fields') && (i as RequestInit | undefined)?.method === 'PUT')![1] as RequestInit).body));
    expect(body.fields).toEqual([{ id: 'g1', source: null, required: false, cols: ['row.initials_surname', 'row.phone', null] }]);
  });

  it('SF-2: on a flat PDF, HQ moves a suggested field, places a new one and takes one off', async () => {
    const hq = session({ area: 'platform', tenant: null, permissions: ['templates.manage'], navigation: nav('hq.templates') });
    const pdf = { ...v(2, false, false, false), file_name: 'SSETA termination form.pdf', file_type: 'pdf' };
    const fields = { fields: [
      { id: 'f1', position: 0, label: 'ID NUMBER', kind: 'text', source: 'learner.id_number', source_label: 'Learner ID number', suggested: 'learner.id_number', required: true, locked: false, place: { page: 1, x: 100, y: 130, w: 180, h: 12 } },
      { id: 'f2', position: 1, label: 'CELL NUMBER', kind: 'text', source: 'learner.phone', source_label: 'Learner phone', suggested: 'learner.phone', required: true, locked: false, place: { page: 1, x: 110, y: 160, w: 180, h: 12 } },
    ], confirmed: false, published: false, editable: true, pages: [{ w: 595, h: 842 }],
    dictionary: [{ key: 'learner.id_number', label: 'Learner ID number' }, { key: 'learner.phone', label: 'Learner phone' }, { key: 'programme.title', label: 'Programme title' }] };
    const calls = mockApi({ '/platform/templates': { data: { templates: [tpl({ kind: 'termination_report', title: 'Termination report', draft: pdf, versions: [pdf, v(1, true)] })], suggestions: [], kinds: { official: ['termination_report'], provider: [] } } },
      '/platform/templates/t1/versions/v2/fields': (init?: RequestInit) => ({ data: init?.method === 'PUT' ? { ...fields, confirmed: true } : fields }) }, hq);
    renderAt('/hq/templates');
    fireEvent.click(within(await screen.findByRole('listitem', { name: 'Termination report' })).getByRole('button', { name: 'Check fields' }));

    expect(await screen.findByText('Page 1 of 1')).toBeInTheDocument();
    const page = screen.getByRole('presentation');
    fireEvent.click(screen.getByRole('button', { name: 'Field: ID NUMBER' }));
    expect(screen.getByText('Click where "ID NUMBER" goes to move it.')).toBeInTheDocument();
    fireEvent.click(page, { clientX: 200, clientY: 136 });
    fireEvent.click(screen.getByRole('button', { name: 'Field: CELL NUMBER' }));
    fireEvent.click(screen.getByRole('button', { name: 'Take this field off' }));
    fireEvent.change(screen.getByLabelText('New field filled from'), { target: { value: 'programme.title' } });
    fireEvent.click(page, { clientX: 40, clientY: 266 });
    expect(screen.getByRole('button', { name: 'Field: Programme title' })).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Save fields' }));

    await waitFor(() => expect(calls.mock.calls.some(([u, i]) => String(u).endsWith('/fields') && (i as RequestInit | undefined)?.method === 'PUT')).toBe(true));
    const body = JSON.parse(String((calls.mock.calls.find(([u, i]) => String(u).endsWith('/fields') && (i as RequestInit | undefined)?.method === 'PUT')![1] as RequestInit).body));
    expect(body.fields).toEqual([
      { id: 'f1', source: 'learner.id_number', required: true, anchor: { page: 1, x: 200, y: 130, w: 180, h: 12 } },
      { id: 'f2', remove: true },
    ]);
    expect(body.add).toEqual([{ label: 'Programme title', source: 'programme.title', required: true, anchor: { page: 1, x: 40, y: 260, w: 180, h: 12 } }]);
  });
});
