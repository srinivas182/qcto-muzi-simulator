import { act, fireEvent, screen } from '@testing-library/react';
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
    act(() => { window.dispatchEvent(new Event(TOUR_EVENT)); });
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
    fireEvent.click(screen.getByRole('button', { name: 'Start the job' }));
    fireEvent.click(await screen.findByRole('button', { name: 'Good morning, service desk' }));
    expect(await screen.findByRole('heading', { name: 'Great work' })).toBeInTheDocument();
    expect(screen.getByText('Done first time')).toBeInTheDocument();
    expect(screen.getAllByRole('link', { name: 'Back to the website' })[0]).toHaveAttribute('href', '/');
    expect(screen.getByRole('link', { name: /Apply for Technical Support/ })).toHaveAttribute('href', '/apply/technical-support');
    expect(screen.getByText(/Developed and Maintained by/)).toBeInTheDocument();
  });
});
