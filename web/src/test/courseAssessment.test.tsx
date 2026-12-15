import { fireEvent, screen, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import type { CourseAssessmentAttempt, CourseAssessmentPaper, CourseAssessmentStage } from '@simuwork/core';
import { mockApi, nav, renderAt, session } from './harness';

/** U2-2: the mid-course assessment: the rules, Part A, Part B real jobs, and the result with the plan. */
describe('U2-2 course assessments', () => {
  const base: CourseAssessmentAttempt = {
    id: 'a1', stage: 'mid', attempt: 1, started_at: '2027-02-10T09:00:00Z', deadline_at: '2099-02-10T10:00:00Z', a_submitted: false, finished: false, minutes_taken: null,
    part_a: { score: null, units: [] }, part_b: { score: null, jobs: [{ id: 's1', unit: 2, title: 'Printer offline', score: null, passed: false, seconds: null }] },
    score: null, passed: null, weak_units: [], next_try_at: null,
  };
  const stage = (over: Partial<CourseAssessmentStage> = {}): CourseAssessmentStage => ({ stage: 'mid', units: [1, 2], questions: 2, minutes: 30, jobs: 1, available: true, passed: false, open: null, next_try_at: null, best: null, attempts: [], ...over });
  const paper = (over: Partial<CourseAssessmentPaper> = {}): CourseAssessmentPaper => ({ ...base, seconds_left: 1800,
    questions: [{ key: 'q1', unit: 1, prompt: 'What do you check first?', options: ['The cable', 'The motherboard'] }, { key: 'q2', unit: 2, prompt: 'Which tool shows a stopped service?', options: ['Services', 'Paint'] }], ...over });

  it('starts, hands in Part A, opens the Part B job, and shows the result with the plan', async () => {
    let state: CourseAssessmentPaper = paper();
    const calls = mockApi({
      '/learn/enrolments/e1/course-assessments': () => ({ data: [stage({ open: state.finished ? null : null, attempts: state.finished ? [state] : [] }), stage({ stage: 'final', units: [1, 2, 3] })] }),
      '/learn/enrolments/e1/course-assessments/mid': () => ({ data: state }),
      '/learn/enrolments/e1/course-assessments/attempts/a1': () => ({ data: state }),
      '/learn/enrolments/e1/course-assessments/attempts/a1/part-a': () => { state = paper({ a_submitted: true, questions: [] }); return { data: state }; },
    }, session({ permissions: ['learning.use'], navigation: nav('learn') }));
    renderAt('/learn/enrolments/e1/assess/mid');
    expect(await screen.findByRole('heading', { name: 'Mid-course assessment' })).toBeInTheDocument();
    expect(screen.getByText(/To pass: 70% overall and at least 50% in every unit/)).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Start the assessment' }));
    expect(await screen.findByText('What do you check first?')).toBeInTheDocument();
    expect(screen.getByRole('timer')).toHaveTextContent('30:00');
    fireEvent.click(screen.getByRole('radio', { name: 'The cable' }));
    fireEvent.click(screen.getByRole('button', { name: 'Hand in Part A (1 not answered)' }));
    expect(await screen.findByText('Part B: real jobs')).toBeInTheDocument();
    const body = JSON.parse(String((calls.mock.calls.find(([u]) => String(u).includes('/part-a'))![1] as RequestInit).body));
    expect(body.answers).toEqual([{ key: 'q1', choice: 0 }]);
    expect(screen.getByRole('link', { name: 'Start the real job' })).toHaveAttribute('href', '/learn/enrolments/e1/simulators/s1?run=job&assess=mid');
  });

  it('a finished attempt shows marks per unit, the plan and when to try again', async () => {
    const done: CourseAssessmentAttempt = { ...base, a_submitted: true, finished: true, minutes_taken: 41, score: 58, passed: false, weak_units: [2], next_try_at: '2099-02-13T10:00:00Z',
      part_a: { score: 50, units: [{ unit: 1, right: 4, asked: 5, percent: 80 }, { unit: 2, right: 1, asked: 5, percent: 20 }] },
      part_b: { score: 65, jobs: [{ id: 's1', unit: 2, title: 'Printer offline', score: 65, passed: false, seconds: 900 }] } };
    mockApi({ '/learn/enrolments/e1/course-assessments': { data: [stage({ attempts: [done], next_try_at: '2099-02-13T10:00:00Z' })] } }, session({ permissions: ['learning.use'], navigation: nav('learn') }));
    renderAt('/learn/enrolments/e1/assess/mid');
    const result = await screen.findByLabelText('Result');
    expect(within(result).getByText('58% · Not yet')).toBeInTheDocument();
    expect(within(result).getByText('Your plan: revise these units')).toBeInTheDocument();
    expect(screen.getByText(/You can try again on/)).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Start/ })).not.toBeInTheDocument();
  });
});
