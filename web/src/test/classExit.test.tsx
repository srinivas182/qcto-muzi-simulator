import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { beforeEach, describe, expect, it } from 'vitest';
import type { CohortDetail } from '@simuwork/core';
import { mockApi, nav, renderAt, session } from './harness';

const detail = {
  id: 'c1', name: 'TS February 2027', centre: { id: 'ce1', name: 'Main campus' }, programme: { id: 'p1', code: 'technical-support', title: 'Technical Support' },
  version: 1, starts_on: '2027-02-03', ends_on: null, qcto_type: 'qualification', qcto_submitted_at: null, qcto_due_on: null, qcto_days_left: null, qcto_qualification_id: null, readiness_type: null,
  join_open: true, archived: false, learners: 2, counts: { enrolled: 2 }, facilitators: [], join_code: 'ABCD2345', free_seats: 0, enrolments: [],
} as unknown as CohortDetail;
const steps = (done: string[]) => ['sor', 'sowe', 'eisa_registration', 'eisa_result', 'certificate'].map((key) => ({ key, done: done.includes(key), done_on: done.includes(key) ? '2027-06-01' : null, reference: null }));
const exit = {
  class: 'TS February 2027', route: 'qcto', ready: 1, blocked: 1, exited: 0, left: 0,
  learners: [
    { enrolment_id: 'e1', learner: 'Sipho Ndlovu', state: 'ready', missing: [], steps: steps(['sor']), termination_report: null },
    { enrolment_id: 'e2', learner: 'Lindiwe Ndlovu', state: 'blocked', missing: ['results', 'queries'], steps: steps([]), termination_report: null },
  ],
};

/** U7-5b: "Ready for exit" on the class page. */
describe('U7-5b ready for exit', () => {
  // 5c-4: the class page's sections open and close; open them all, as a person would to look.
  beforeEach(() => { localStorage.setItem('sw.class.sections', JSON.stringify({ path: true, mastery: true, exit: true, report: true, join: true, archive: true })); });
  it('shows what blocks each learner, records the next step and logs a SETA query', async () => {
    const calls = mockApi({
      '/cohorts/c1': { data: detail }, '/cohorts/c1/exit': { data: exit }, '/seta-queries': { data: [] },
      '/enrolments/e1/exit-steps/sowe': { data: {} }, '/seta-queries/new': { data: {} },
    }, session({ permissions: ['classes.view', 'learners.view', 'learners.manage'], navigation: nav('admin', 'admin.cohorts') }));
    renderAt('/admin/cohorts/c1');
    const box = within(await screen.findByLabelText('Ready for exit'));
    expect(box.getByText('1 ready · 1 with gaps · 0 exited')).toBeInTheDocument();
    expect(box.getByText('Still needed: results, open SETA query')).toBeInTheDocument();

    const sipho = within(box.getByRole('listitem', { name: 'Sipho Ndlovu' }));
    fireEvent.click(sipho.getByRole('button', { name: 'Record: Statement of Work Experience' }));
    fireEvent.change(sipho.getByLabelText('Reference'), { target: { value: 'SOWE-1' } });
    fireEvent.click(sipho.getByRole('button', { name: 'Save' }));
    await waitFor(() => expect(calls.mock.calls.some(([u, i]) => String(u).endsWith('/enrolments/e1/exit-steps/sowe') && (i as RequestInit).method === 'PUT')).toBe(true));

    fireEvent.change(box.getByLabelText('What the SETA asked'), { target: { value: 'ID copy is not certified.' } });
    fireEvent.click(box.getByRole('button', { name: 'Log query' }));
    await waitFor(() => {
      const post = calls.mock.calls.find(([u, i]) => String(u).endsWith('/seta-queries') && (i as RequestInit | undefined)?.method === 'POST');
      expect(JSON.parse(String((post![1] as RequestInit).body))).toMatchObject({ cohort_id: 'c1', summary: 'ID copy is not certified.' });
    });
  });
  it('SF-4d: shows what is still missing for the verification visit and lets staff tick a check with a note', async () => {
    const verification = { percent: 50, ready: 2, total: 4, learners: 2, sections: [
      { key: 'provider', items: [{ key: 'accreditation', kind: 'auto', done: true, detail: { number: 'SDP-77', expires: '2028-01-01' } }, { key: 'policies', kind: 'tick', done: false, note: null, by: null }] },
      { key: 'learners', items: [{ key: 'induction', kind: 'auto', done: false, detail: { have: 1, of: 2 }, missing: ['Lindiwe Ndlovu'] }, { key: 'attendance', kind: 'auto', done: true, detail: { sessions: 12 } }] },
    ] };
    const calls = mockApi({ '/cohorts/c1': { data: detail }, '/cohorts/c1/exit': { data: exit }, '/seta-queries': { data: [] },
      '/cohorts/c1/verification': { data: verification }, '/cohorts/c1/verification/policies': { data: verification } },
    session({ permissions: ['classes.view', 'learners.view', 'learners.manage'], navigation: nav('admin', 'admin.cohorts') }));
    renderAt('/admin/cohorts/c1');
    const card = within(await screen.findByRole('region', { name: 'Moderation and verification readiness' }));
    expect(await card.findByText('2 of 4 ready')).toBeInTheDocument();
    expect(card.getByText('1 of 2 learners')).toBeInTheDocument();
    expect(card.getByText('Still to do: Lindiwe Ndlovu')).toBeInTheDocument();
    expect(card.getByText('12 sessions recorded')).toBeInTheDocument();
    const label = 'QMS policies in place: assessment, moderation, appeals and grievances, confidentiality, record keeping';
    fireEvent.change(card.getByLabelText(`Note for ${label}`), { target: { value: 'QMS v3, file 2' } });
    fireEvent.click(card.getByLabelText(`Done: ${label}`));
    await waitFor(() => {
      const put = calls.mock.calls.find(([u, i]) => String(u).endsWith('/cohorts/c1/verification/policies') && (i as RequestInit | undefined)?.method === 'PUT');
      expect(JSON.parse(String((put?.[1] as RequestInit).body))).toEqual({ done: true, note: 'QMS v3, file 2' });
    });
  });
  it('SF-4e-1: shows who still owes a signature and reminds them', async () => {
    const item = (key: string, state: string, extra: Record<string, unknown> = {}) => ({ key, state, can_remind: false, reminded_at: null, reminders: 0, ...extra });
    const trail = (reminded: string | null) => ({ totals: { signed: 2, waiting: 2, outdated: 0, not_started: 1, na: 1 }, learners: [
      { enrolment_id: 'e1', learner: 'Thandiwe Mokoena', missing: 2, items: [
        item('contract:learner', 'signed', { name: 'Thandiwe Mokoena', at: '2027-02-01T09:00:00Z', via: 'link' }),
        item('contract:provider', 'na'),
        item('induction', 'waiting', { who: 'Thandiwe Mokoena', can_remind: reminded === null, reminded_at: reminded, reminders: reminded ? 1 : 0 }),
        item('statement', 'waiting', { who: 'Lerato Dube', can_remind: true, days: 2 }),
        item('letter', 'not_started', { staff_task: true }),
      ] },
      { enrolment_id: 'e2', learner: 'Sipho Ndlovu', missing: 0, items: [item('induction', 'signed', { name: 'Sipho Ndlovu', at: '2027-02-01T09:00:00Z', via: 'app' })] },
    ] });
    const calls = mockApi({ '/cohorts/c1': { data: detail }, '/cohorts/c1/exit': { data: exit }, '/seta-queries': { data: [] },
      '/cohorts/c1/verification': { data: { percent: 0, ready: 0, total: 0, learners: 0, sections: [] } },
      '/cohorts/c1/signatures': { data: trail(null) }, '/cohorts/c1/signatures/remind': { data: { ...trail('2027-02-03T09:00:00Z'), channel: 'sms' } } },
    session({ permissions: ['classes.view', 'learners.view', 'learners.manage'], navigation: nav('admin', 'admin.cohorts') }));
    renderAt('/admin/cohorts/c1');
    const card = within(await screen.findByRole('region', { name: 'Signature trail' }));
    expect(await card.findByText('2 signed · 2 still owed')).toBeInTheDocument();
    expect(card.queryByText('Sipho Ndlovu')).not.toBeInTheDocument(); // only learners still owing, until "show every learner"
    const t = within(card.getByRole('listitem', { name: 'Thandiwe Mokoena' }));
    expect(t.getByText('Waiting for Lerato Dube')).toBeInTheDocument();
    expect(t.queryByText(/Contract: academy/)).not.toBeInTheDocument();
    fireEvent.click(t.getByRole('button', { name: 'Remind: Induction: learner' }));
    await waitFor(() => {
      const post = calls.mock.calls.find(([u, i]) => String(u).endsWith('/cohorts/c1/signatures/remind') && (i as RequestInit | undefined)?.method === 'POST');
      expect(JSON.parse(String((post?.[1] as RequestInit).body))).toEqual({ enrolment_id: 'e1', item: 'induction' });
    });
    expect(await t.findByText(/Reminded .* \(1 in all\)/)).toBeInTheDocument();
    fireEvent.click(card.getByLabelText('Show every learner and signature'));
    expect(card.getByText('Sipho Ndlovu')).toBeInTheDocument();
  });
  it('SF-4a-2: MICT sheets say who is left out and download when ready', async () => {
    const calls = mockApi({ '/cohorts/c1': { data: detail }, '/cohorts/c1/exit': { data: exit }, '/seta-queries': { data: [] },
      '/cohorts/c1/verification': { data: { percent: 0, ready: 0, total: 0, learners: 0, sections: [] } },
      '/cohorts/c1/signatures': { data: { totals: { signed: 0, waiting: 0, outdated: 0, not_started: 0, na: 0 }, learners: [] } },
      '/cohorts/c1/mict': { data: { included: 1, unit_standards: 3, credits: 15, problems: [], not_included: [{ name: 'Sipho Ndlovu', reason: 'no_sor' }],
        nlrd: { learners: 2, complete: 1, missing: [{ name: 'Sipho Ndlovu', columns: ['DATE OF BIRTH', 'PROVINCE'] }] }, report: { learners: 2, sample: 1 },
        exit_reports: { learners: 2, competent: 1, not_yet: 0, in_progress: 1, moderated: 0, sample_met: false, open: 0 } } },
      '/cohorts/c1/mict/sor.xlsx': new Blob(['xlsx']), '/cohorts/c1/mict/nlrd.xlsx': new Blob(['xlsx']), '/cohorts/c1/mict/verification-report.docx': new Blob(['docx']), '/cohorts/c1/moderation-report.pdf': new Blob(['%PDF']),
      '/cohorts/c1/mict/pack': { data: { ready: 1, total: 2, requested_on: '2026-12-04', due_on: '2026-12-21', days_left: 1, items: [
        { key: 'verification_report', ready: true, why: null, detail: {} }, { key: 'accreditation_letter', ready: false, why: 'upload_on_verification_documents', detail: {} }] } },
      '/cohorts/c1/mict/pack.zip': new Blob(['zip']) },
    session({ permissions: ['classes.view', 'learners.view', 'reports.export'], navigation: nav('admin', 'admin.cohorts') }));
    renderAt('/admin/cohorts/c1');
    // SF-4a-5: the pack, with the deadline and one ZIP
    const pack = within(await screen.findByRole('region', { name: 'MICT exit verification pack' }));
    expect(pack.getByText('1 of 2 documents ready')).toBeInTheDocument();
    expect(pack.getByText(/1 working days left/)).toBeInTheDocument();
    expect(pack.getByText('Upload it on Verification documents.')).toBeInTheDocument();
    fireEvent.change(pack.getByLabelText("MICT's email arrived on"), { target: { value: '2026-12-07' } });
    fireEvent.click(pack.getByRole('button', { name: 'Save date' }));
    await waitFor(() => {
      const put = calls.mock.calls.find(([u, i]) => String(u).endsWith('/cohorts/c1/mict/pack') && (i as RequestInit | undefined)?.method === 'PUT');
      expect(JSON.parse(String((put?.[1] as RequestInit).body))).toEqual({ requested_on: '2026-12-07' });
    });
    fireEvent.click(pack.getByRole('button', { name: 'Download pack (ZIP)' }));
    await waitFor(() => expect(calls.mock.calls.some(([u]) => String(u).endsWith('/cohorts/c1/mict/pack.zip'))).toBe(true));
    const card = within(await screen.findByRole('region', { name: 'MICT exit verification sheets' }));
    expect(card.getByText('1 learners with an issued Statement of Results · 3 unit standards · 15 credits')).toBeInTheDocument();
    expect(card.getByText('Not included (no Statement of Results yet): Sipho Ndlovu')).toBeInTheDocument();
    fireEvent.click(card.getByRole('button', { name: 'Download SoR sheet' }));
    await waitFor(() => expect(calls.mock.calls.some(([u]) => String(u).endsWith('/cohorts/c1/mict/sor.xlsx'))).toBe(true));
    // SF-4a-3: the NLRD sheet, with each learner's empty columns by MICT's names
    expect(card.getByText('NLRD bulk upload: 2 learners, 1 with every column MICT needs')).toBeInTheDocument();
    expect(card.getByText(': DATE OF BIRTH, PROVINCE', { exact: false })).toBeInTheDocument();
    fireEvent.click(card.getByRole('button', { name: 'Download NLRD sheet' }));
    await waitFor(() => expect(calls.mock.calls.some(([u]) => String(u).endsWith('/cohorts/c1/mict/nlrd.xlsx'))).toBe(true));
    // SF-4a-4: the verification report (Word)
    expect(card.getByText(/the 1-learner sample and the learner list/)).toBeInTheDocument();
    fireEvent.click(card.getByRole('button', { name: 'Download verification report' }));
    await waitFor(() => expect(calls.mock.calls.some(([u]) => String(u).endsWith('/cohorts/c1/mict/verification-report.docx'))).toBe(true));
    // SF-4a-4b: assessment and moderation reports
    expect(card.getByText('The 25% moderation sample is not met yet.')).toBeInTheDocument();
    fireEvent.click(card.getByRole('button', { name: 'Download moderation report' }));
    await waitFor(() => expect(calls.mock.calls.some(([u]) => String(u).endsWith('/cohorts/c1/moderation-report.pdf'))).toBe(true));
  });
});
