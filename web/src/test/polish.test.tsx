import { act, waitFor, fireEvent, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it } from 'vitest';
import type { LearnScenario } from '@simuwork/core';
import { TOUR_EVENT } from '../components/shell/Tour';
import { mockApi, nav, renderAt, session } from './harness';

beforeEach(() => localStorage.clear());
const base = { hints: [], why: '', outcome: null, lesson: null, critical: false, only: [] as string[], sets: {}, wrong: [] };

describe('W6 polish', () => {
  it('the tour walks an admin through the menu and can be replayed', async () => {
    mockApi({}, session({ permissions: ['tenant.dashboard.view', 'learners.manage', 'branding.manage'], navigation: nav('admin', 'admin.learners', 'admin.website') }));
    renderAt('/admin');
    await screen.findAllByRole('link', { name: /admin.learners|Learners/ });
    // The tour loads on demand: send the start event until it is listening (an event sent before it mounts is lost).
    await waitFor(() => {
      act(() => { window.dispatchEvent(new Event(TOUR_EVENT)); });
      expect(screen.getByRole('dialog', { name: 'Welcome tour' })).toBeInTheDocument();
    }, { timeout: 5000 });
    const tour = screen.getByRole('dialog', { name: 'Welcome tour' });
    expect(tour).toHaveTextContent('Welcome to your academy');
    expect(tour).toHaveTextContent('1 of 5'); // welcome, dashboard, learners, website, end
    fireEvent.click(screen.getByRole('button', { name: 'Next' }));
    expect(screen.getByRole('dialog')).toHaveTextContent('Your dashboard: today at a glance');
    fireEvent.click(screen.getByRole('button', { name: 'Skip tour' }));
    expect(screen.queryByRole('dialog', { name: 'Welcome tour' })).toBeNull();
    expect(localStorage.getItem('sw.tour.u1')).toBe('done');
  });

  it('a website visitor tries a simulator without signing in and is invited to apply', async () => {
    const sc: LearnScenario = {
      id: 's1', code: 'TS-S99', title: 'A quick fix', summary: 'One safe move.', minutes: 3, content_version: 1, locale: 'en', lessons: {}, results: { practice: null, job: null },
      content: { scene: 'phone-call', pass_mark: 70, variants: [], job: null, steps: [{ ...base, id: 'greet', type: 'choose', prompt: 'Answer the call.', options: ['Good morning, service desk', 'What?'], answer: 0, line: 'Hello?' }] },
    };
    mockApi({ '/site/taster': { data: { academy: 'Ubuntu Skills Academy', programme: { title: 'Technical Support', slug: 'technical-support' }, scenario: sc } } });
    renderAt('/try');
    expect(await screen.findByRole('heading', { level: 1, name: 'A quick fix' })).toBeInTheDocument();
    // Guided first: the right reply is marked, and the end recaps what they did and why.
    fireEvent.click(screen.getByRole('button', { name: 'Show me how (guided)' }));
    fireEvent.click(await screen.findByRole('button', { name: 'Put on your headset and answer' })); // C5: the call rings first
    expect(await screen.findByText('Pick the answer marked “This one”.')).toBeInTheDocument();
    fireEvent.click(await screen.findByRole('button', { name: /Good morning, service desk/ }));
    expect(await screen.findByRole('heading', { name: 'Job done' })).toBeInTheDocument();
    expect(screen.getByText('Answer the call.')).toBeInTheDocument();
    // Then on their own, for a score.
    fireEvent.click(screen.getByRole('button', { name: 'Do it on my own (scored)' }));
    fireEvent.click(await screen.findByRole('button', { name: 'Put on your headset and answer' }));
    expect(screen.queryByText('This one')).toBeNull();
    fireEvent.click(await screen.findByRole('button', { name: 'Good morning, service desk' }));
    expect(await screen.findByRole('heading', { name: 'Great work' })).toBeInTheDocument();
    expect(screen.getByText('Done first time')).toBeInTheDocument();
    expect(screen.getAllByRole('link', { name: 'Back to the website' })[0]).toHaveAttribute('href', '/');
    expect(screen.getByRole('link', { name: /Apply for Technical Support/ })).toHaveAttribute('href', '/apply/technical-support?from=try');
    expect(screen.getByText(/Developed and Maintained by/)).toBeInTheDocument();
  });
});
