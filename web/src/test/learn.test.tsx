import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { LearnHomeData, QctoDetails } from '@simuwork/core';
import { mockApi, nav, renderAt, session } from './harness';

afterEach(() => vi.unstubAllGlobals());

const learner = () => session({ permissions: ['learning.use'], navigation: nav('learn', 'learn.details', 'learn.documents', 'learn.account') });
const home: LearnHomeData = {
  learner: { name: 'Sipho Ndlovu', qcto_missing: 3 },
  enrolments: [{
    id: 'e1', status: 'enrolled', progress: 0, started: false, programme: { code: 'technical-support', title: 'Technical Support', prefix: 'TS' }, version: 1,
    cohort: { name: 'TS February 2027', centre: 'Durban campus', facilitators: ['Ayesha Patel'] }, starts_on: '2020-02-03', ends_on: '2099-12-03', days_left: 120, seat_returns_on: '2099-02-17', next: null,
  }],
};
const sent = (calls: ReturnType<typeof mockApi>, end: string, method: string) => calls.mock.calls.find(([u, i]) => String(u).endsWith(end) && (i as RequestInit | undefined)?.method === method);

describe('Learner home', () => {
  it('shows my programme, cohort, days left and asks me to complete my details', async () => {
    mockApi({ '/learn/home': { data: home } }, learner());
    renderAt('/learn');
    expect((await screen.findAllByRole('heading', { name: 'Technical Support' })).length).toBeGreaterThan(0);
    expect(await screen.findByText(/120 days left/)).toBeInTheDocument();
    expect(screen.getAllByText(/TS February 2027/).length).toBeGreaterThan(0);
    expect(screen.getByText(/Ayesha Patel/)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /Complete your details/ })).toHaveAttribute('href', '/learn/details');
  });

  it('starts the programme when I tap Start learning', async () => {
    const calls = mockApi({ '/learn/home': { data: home }, '/learn/enrolments/e1/start': { data: { status: 'active' } } }, learner());
    renderAt('/learn');
    fireEvent.click(await screen.findByRole('button', { name: 'Start learning' }));
    await waitFor(() => expect(sent(calls, '/learn/enrolments/e1/start', 'POST')).toBeDefined());
  });

  it('lets a learner with no class type a join code', async () => {
    mockApi({ '/learn/home': { data: { learner: null, enrolments: [] } } }, learner());
    renderAt('/learn');
    expect(await screen.findByText(/not in a class yet/)).toBeInTheDocument();
    fireEvent.change(screen.getByLabelText('Class code'), { target: { value: 'abcd2345' } });
    fireEvent.click(screen.getByRole('button', { name: 'Join' }));
    expect(await screen.findByText('ABCD2345')).toBeInTheDocument(); // the join page
  });

  it('saves my own QCTO details', async () => {
    const details: QctoDetails = { title: null, middle_name: null, alt_id_type: null, nationality_code: 'SA', citizen_status: 'SA', immigrant_status: '03', socioeconomic_code: null,
      home_address: null, postal_address: null, province_code: null, stats_area_code: null, flc_code: null, flc_sor_number: null, popi_agreed_at: '2027-01-01', equity: null,
      disability_status: null, disability_rating: null, missing: ['title'] };
    const calls = mockApi({ '/learn/me/qcto': { data: details }, '/learn/home': { data: home } }, learner());
    renderAt('/learn/details');
    fireEvent.change(await screen.findByLabelText('Title', {}, { timeout: 4000 }), { target: { value: 'Mr' } });
    expect(screen.getByText(/QCTO asks every learner for this/)).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Save details' }));
    await waitFor(() => expect(sent(calls, '/learn/me/qcto', 'PATCH')).toBeDefined());
    expect(JSON.parse(String((sent(calls, '/learn/me/qcto', 'PATCH')![1] as RequestInit).body))).toMatchObject({ title: 'Mr' });
  });

  it('13 Dec: the Courses and Simulate menus show my lessons and simulators, not "On the way"', async () => {
    const act = (id: string, kind: 'lesson' | 'scenario', title: string, status: 'new' | 'started' | 'done') => ({ id, kind, code: id, title, summary: null, minutes: 5, required: true, content_version: 1, outcomes: [], status, best_score: null, attempts: 0 });
    mockApi({ '/learn/home': { data: home }, '/learn/enrolments/e1/activities': { data: { progress: 10, activities: [act('l1', 'lesson', 'Logging a support request', 'done'), act('l2', 'lesson', 'Working a ticket to the end', 'new'), act('s1', 'scenario', 'A PC won’t boot', 'new')] } } },
      session({ permissions: ['learning.use'], navigation: nav('learn', 'learn.courses', 'learn.simulate') }));
    renderAt('/learn/courses');
    expect(await screen.findByText('1 of 2 lessons done')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /Working a ticket to the end/ })).toHaveAttribute('href', '/learn/enrolments/e1/lessons/l2');
    expect(screen.queryByText('On the way')).not.toBeInTheDocument();
    renderAt('/learn/simulate');
    expect(await screen.findByRole('heading', { level: 1, name: 'Challenges' })).toBeInTheDocument(); // U1-3: Home · Courses · Challenges · Me
    expect(screen.queryByText('On the way')).not.toBeInTheDocument();
  });

  it('P2d-2: Simulate shows my coding weak spots, each opening its job with an AI job aimed at it', async () => {
    mockApi({ '/learn/home': { data: home }, '/learn/enrolments/e1/activities': { data: { progress: 10, activities: [] } },
      '/learn/enrolments/e1/weak-spots': { data: { available: true, spots: [{ tag: 'off-by-one', language: 'javascript', count: 3, activity_id: 'c2', code: 'JSP-S02', title: 'Taxi rank board' }] } } },
    session({ permissions: ['learning.use'], navigation: nav('learn', 'learn.simulate') }));
    renderAt('/learn/simulate');
    expect(await screen.findByRole('heading', { name: 'Practise my weak spots' })).toBeInTheDocument();
    expect(screen.getByText(/Arrays start at 0, so the last index is length - 1/)).toBeInTheDocument();
    expect(screen.getByText('Seen 3 times, most in "Taxi rank board"')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Practise with AI' })).toHaveAttribute('href', '/learn/enrolments/e1/simulators/c2?run=practice&ai=off-by-one');
  });

  it('U5-1b: Challenges lists the real jobs passed by level with the mark; Me has my skills, marks, passport, language and data saver', async () => {
    const sim = (id: string, title: string, difficulty: 'easy' | 'medium' | 'tough', job: { best: number; passed: boolean; passed_at: string } | null) => ({ id, kind: 'scenario' as const, code: id, title, summary: null, minutes: 12, required: true, content_version: 1, outcomes: [], status: 'new' as const, best_score: null, attempts: 0, family: 'PSU', difficulty, practice: null, job });
    const stops = [{ type: 'unit', number: 1, title: 'Power', credits: 4, outcomes: 1, check: null, minutes: 60, done: false, started: true, percent: 50, lessons: [],
      simulators: [sim('a', 'Dead PSU', 'easy', { best: 74, passed: true, passed_at: '2027-02-12T09:05:00Z' }), sim('b', 'Finance 16 GB upgrade', 'medium', { best: 82, passed: true, passed_at: '2027-02-17T11:20:00Z' }), sim('c', 'Server room, no display', 'tough', null)] }];
    mockApi({ '/learn/home': { data: { ...home, enrolments: [{ ...home.enrolments[0]!, started: true }] } }, '/learn/enrolments/e1/activities': { data: { progress: 10, activities: [] } },
      '/learn/enrolments/e1/path': { data: { progress: 50, credits: { earned: 0, total: 4 }, units_done: 0, units: 1, next: null, stops } },
      '/learn/enrolments/e1/rewards': { data: { strengths: [{ outcome: 'TS-1', text: 'Diagnose a PC', ratio: 0.9, status: 'strong', practise: 'a' }, { outcome: 'TS-2', text: 'Explain to customer', ratio: 0.2, status: 'weak', practise: 'b' }], badges: [{ id: 'real_job', earned: true }] } } },
    session({ permissions: ['learning.use'], navigation: nav('learn', 'learn.simulate', 'learn.progress') }));
    renderAt('/learn/simulate');
    const ladder = await screen.findByRole('list', { name: 'Real jobs passed' });
    expect(within(ladder).getAllByRole('listitem')[0]).toHaveTextContent('Level 2 · Finance 16 GB upgrade');
    expect(within(ladder).getAllByRole('listitem')[0]).toHaveTextContent('82');
    renderAt('/learn/progress');
    expect(await screen.findByText('Diagnose a PC')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /My marks/ })).toHaveAttribute('href', '/learn/enrolments/e1/report');
    expect(screen.getByRole('link', { name: /My skills passport/ })).toHaveAttribute('href', '/learn/enrolments/e1/rewards');
    expect(screen.getByRole('button', { name: 'isiZulu' })).toBeInTheDocument();
    expect(screen.getByRole('switch', { name: 'Data saver' })).toBeInTheDocument();
  });
});
