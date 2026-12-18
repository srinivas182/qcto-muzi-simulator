import { fireEvent, screen, waitFor } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';

const row = (value: string, m: number, n: number, short = false) => ({ value, judgements: n, moderated: m, rate: Math.round((100 * m) / n), short });

/** U7-4a: sample coverage by stratum, and topping it up. */
describe('U7-4a moderation coverage', () => {
  it('flags short groups and tops up the sample', async () => {
    const cov = { module: null, modules: ['PM-01'], rate_target: 25, judgements: 8, moderated: 1, rate: 13, short: 2,
      dimensions: { centre: [row('Soweto', 1, 8, true)], assessor: [row('Thandi', 1, 4), row('Ben', 0, 4, true)], gender: [], equity: [], disability: [], result: [] } };
    const calls = mockApi({
      '/moderation?status=open': { data: [] }, '/cohorts': { data: [{ id: 'c1', name: 'TS March' }] },
      '/cohorts/c1/moderation/coverage': { data: cov },
      '/cohorts/c1/moderation/top-up': { data: { ...cov, added: 2, moderated: 3, rate: 38, short: 0 } },
    }, session({ permissions: ['moderation.perform', 'classes.view'], navigation: nav('moderate') }));
    renderAt('/moderate');
    fireEvent.click(await screen.findByRole('tab', { name: 'Sample coverage' }));
    expect(await screen.findByText('1 of 8 judgements moderated (13%; at least 25%)')).toBeInTheDocument();
    expect(screen.getByText('2 groups have too few moderated. Top up the sample.')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Top up the sample' }));
    await waitFor(() => expect(calls.mock.calls.some(([u]) => String(u).endsWith('/top-up'))).toBe(true));
    expect(await screen.findByText('Every group is covered.')).toBeInTheDocument();
  });
});
