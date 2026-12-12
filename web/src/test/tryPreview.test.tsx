import { fireEvent, screen, waitFor } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { mockApi, renderAt } from './harness';

/** C6a: the academy's Try page lists the programme's jobs by skill family; HQ's open ones play here without sign-up. */
describe('Try page: more jobs to try', () => {
  const scenario = (code: string, title: string) => ({
    id: code, code, title, summary: null, minutes: 6, content_version: 1, locale: 'en', lessons: {}, results: { practice: null, job: null }, audio: [],
    content: { scene: 'phone-bench', pass_mark: 70, variants: [], job: null, steps: [{ id: 'on', type: 'tap', target: 'phone-power', prompt: 'Try to switch it on.', why: null, hint: null, critical: false, points: 10 }] },
  });
  const catalogue = [
    { family: 'Charging and power', sims: [
      { code: 'CPR-S02', title: 'A phone that won’t charge', summary: 'The port or the cable?', minutes: 6, scene: 'phone-bench', level: 'open' },
      { code: 'CPR-S03', title: 'Battery swelling', summary: null, minutes: 8, scene: 'phone-bench', level: 'open' },
      { code: 'CPR-S04', title: 'A fast-charge fault', summary: null, minutes: 7, scene: 'phone-bench', level: 'free' },
    ] },
    { family: 'Screens', sims: [{ code: 'CPR-S05', title: 'A cracked screen', summary: null, minutes: 9, scene: 'phone-bench', level: 'locked' }] },
  ];

  it('plays an open job by its code, and shows what unlocks the others', async () => {
    const fetchMock = mockApi({ '/site/taster': { data: { academy: 'Ubuntu Skills Academy', programme: { title: 'Cellphone Repair', slug: 'cellphone-repair' },
      featured: 'CPR-S02', catalogue, scenario: scenario('CPR-S03', 'Battery swelling') } } });
    renderAt('/try/cellphone-repair?sim=CPR-S03');
    expect(await screen.findByRole('heading', { name: 'More jobs in this programme' })).toBeInTheDocument();
    expect(fetchMock.mock.calls.some(([u]) => String(u).includes('programme=cellphone-repair&sim=CPR-S03'))).toBe(true);
    expect(screen.getByText('You are on this one')).toBeInTheDocument();
    // The guided taster stays at the programme's address; the free one says how it opens; the locked one leads to applying.
    expect(screen.getByRole('link', { name: 'Try it' })).toHaveAttribute('href', '/try/cellphone-repair');
    expect(screen.getByRole('button', { name: 'Sign up free to play' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Enrol to unlock' })).toHaveAttribute('href', '/apply/cellphone-repair?from=try');
    expect(screen.getByRole('heading', { name: 'Screens' })).toBeInTheDocument();
  });

  it('C6b: a visitor signs up free with a first name, email and consent; the free job opens and the key stays in this browser', async () => {
    localStorage.clear();
    let body: Record<string, unknown> | null = null;
    const fetchMock = mockApi({
      '/site/taster': (init?: RequestInit) => {
        const keyed = new Headers(init?.headers).get('X-Preview-Key') === 'k'.repeat(64);
        return { data: { academy: 'Ubuntu Skills Academy', programme: { title: 'Cellphone Repair', slug: 'cellphone-repair' }, featured: 'CPR-S02', catalogue,
          me: keyed ? { name: 'Thandi', confirmed: false, runs: { 'CPR-S04': { score: 80, stars: 2, plays: 1 } } } : null, scenario: scenario('CPR-S02', 'A phone that won’t charge') } };
      },
      '/site/preview/signups': (init?: RequestInit) => { body = JSON.parse(String(init?.body)) as Record<string, unknown>; return { data: { key: 'k'.repeat(64), me: { name: 'Thandi', confirmed: false, runs: {} } } }; },
    });
    renderAt('/try/cellphone-repair');
    fireEvent.click(await screen.findByRole('button', { name: 'Sign up free to play' }));
    fireEvent.change(screen.getByLabelText('First name'), { target: { value: 'Thandi' } });
    fireEvent.change(screen.getByLabelText('Email address'), { target: { value: 'thandi@example.com' } });
    fireEvent.click(screen.getByRole('checkbox', { name: /Ubuntu Skills Academy may keep my first name and email/ }));
    fireEvent.click(screen.getByRole('button', { name: 'Sign up and play' }));
    await waitFor(() => expect(body).toEqual({ programme: 'cellphone-repair', name: 'Thandi', email: 'thandi@example.com', consent: true, locale: 'en' }));

    // Signed up: the free job plays, the best result shows, and the key is kept for this programme only.
    expect(await screen.findByText(/Signed up as Thandi/)).toBeInTheDocument();
    expect(screen.getByText('Your best: 80%')).toBeInTheDocument();
    expect(screen.getAllByRole('link', { name: 'Try it' }).map((a) => a.getAttribute('href'))).toContain('/try/cellphone-repair?sim=CPR-S04');
    expect(localStorage.getItem('sw.preview.cellphone-repair')).toBe('k'.repeat(64));
    expect(fetchMock.mock.calls.some(([u, i]) => String(u).includes('/site/taster') && new Headers((i as RequestInit | undefined)?.headers).get('X-Preview-Key') === 'k'.repeat(64))).toBe(true);

    // "Not you?" forgets the key in this browser.
    fireEvent.click(screen.getByRole('button', { name: 'Not you?' }));
    expect(await screen.findByRole('button', { name: 'Sign up free to play' })).toBeInTheDocument();
    expect(localStorage.getItem('sw.preview.cellphone-repair')).toBeNull();
  });
});
