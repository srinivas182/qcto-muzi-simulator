import { screen } from '@testing-library/react';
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
    expect(screen.getByText('Free with sign-up, opening soon')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Enrol to unlock' })).toHaveAttribute('href', '/apply/cellphone-repair?from=try');
    expect(screen.getByRole('heading', { name: 'Screens' })).toBeInTheDocument();
  });
});
