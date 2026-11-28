import { fireEvent, screen, waitFor } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import type { LearnAssessmentItem, ModerationItem, ModerationReport } from '@simuwork/core';
import { mockApi, nav, renderAt, session } from './harness';

const moderator = () => session({ permissions: ['classes.view', 'assessments.review', 'moderation.perform'], navigation: nav('moderate') });
const item: ModerationItem = {
  id: 'm1', reason: 'appeal', status: 'open', subject_type: 'decision', subject_id: 'd1', learner: 'Sipho Ndlovu', enrolment_id: 'e1', assessor: 'Lindiwe', moderator: null,
  task: { id: 't1', code: 'TS-P01', title: 'Fix the slow PC', kind: 'simulator' }, result: 'not_yet', note: null, appeal_text: 'I switched off at the wall first.', at: '2027-02-10T09:00:00Z', decided_at: null,
  evidence: { attempt_id: 'a1', round: 1, feedback: 'Switch off first.', observation: null, hash: null, withdrawn: false },
};

describe('Moderation', () => {
  it('lists the sample with appeals first, and a moderator answers an appeal with a note the learner sees', async () => {
    const calls = mockApi({ '/moderation': { data: [item] }, '/moderation/m1': (init?: RequestInit) => (init?.method === 'POST' ? { data: { ...item, status: 'agreed', note: 'The case was opened first.', moderator: 'Nomsa', decided_at: '2027-02-11T09:00:00Z' } } : { data: item }) }, moderator());
    renderAt('/moderate');
    fireEvent.click(await screen.findByRole('link', { name: /Sipho Ndlovu/ }));
    expect(await screen.findByText('I switched off at the wall first.')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Open the evidence' })).toHaveAttribute('href', '/assess/runs/a1');
    fireEvent.click(screen.getByRole('radio', { name: 'Uphold the appeal' }));
    expect(screen.getByRole('button', { name: 'Save verdict' })).toBeDisabled(); // sending back needs a reason
    fireEvent.click(screen.getByRole('radio', { name: 'The result stands' }));
    fireEvent.change(screen.getByLabelText('Note (optional)'), { target: { value: 'The case was opened first.' } });
    fireEvent.click(screen.getByRole('button', { name: 'Save verdict' }));
    expect(await screen.findByText(/^Nomsa · /)).toBeInTheDocument();
    const post = calls.mock.calls.find(([, i]) => (i as RequestInit | undefined)?.method === 'POST')!;
    expect(JSON.parse(String((post[1] as RequestInit).body))).toEqual({ verdict: 'agreed', note: 'The case was opened first.' });
  });

  it('shows the report per assessor with the agreement rate', async () => {
    const report: ModerationReport = { from: '2026-11-12', to: '2027-02-10', assessors: [{ assessor: 'Lindiwe', judgements: 12, not_yet: 3, sampled: 5, agreed: 4, sent_back: 1, open: 0, agreement: 80 }], appeals: { made: 1, upheld: 1, sent_back: 0, open: 0 } };
    mockApi({ '/moderation': { data: [] }, '/moderation/report': { data: report } }, moderator());
    renderAt('/moderate');
    fireEvent.click(await screen.findByRole('tab', { name: 'Report' }));
    expect(await screen.findByText('80%')).toBeInTheDocument();
    expect(screen.getByText('Appeals: 1 made, 1 where the result stands, 0 upheld, 0 open.')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Download CSV' }).getAttribute('href')).toMatch(/format=csv/);
  });

  it('a learner appeals a not-yet-competent result', async () => {
    const x: LearnAssessmentItem = { id: 't1', code: 'TS-P01', title: 'Fix the slow PC', component: 'practical', kind: 'simulator', outcomes: [], minutes: null, questions: null, pass_mark: null,
      attempts_allowed: 3, attempts_used: 1, open_sitting: null, waiting_for_marking: false, result: 'not_yet', best_score: null, feedback: null, appeal: { subject_type: 'decision', subject_id: 'd1', status: null, note: null, can: true } };
    const calls = mockApi({ '/learn/enrolments/e1/assessments': { data: [x] }, '/learn/appeals': { data: { id: 'm1', status: 'open' } } }, session({ permissions: ['learning.use'], navigation: nav('learn') }));
    renderAt('/learn/enrolments/e1/assessments');
    fireEvent.click(await screen.findByRole('button', { name: 'Appeal this result' }));
    fireEvent.change(screen.getByLabelText('Why do you think the result is not right?'), { target: { value: 'I switched off at the wall first.' } });
    fireEvent.click(screen.getByRole('button', { name: 'Send appeal' }));
    await waitFor(() => expect(calls.mock.calls.some(([u]) => String(u).endsWith('/learn/appeals'))).toBe(true));
    const post = calls.mock.calls.find(([u]) => String(u).endsWith('/learn/appeals'))!;
    expect(JSON.parse(String((post[1] as RequestInit).body))).toEqual({ subject_type: 'decision', subject_id: 'd1', text: 'I switched off at the wall first.' });
  });
});
