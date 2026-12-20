import { fireEvent, screen, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';

afterEach(() => vi.unstubAllGlobals());

const details = (missing: string[]) => ({ data: { title: null, middle_name: null, alt_id_type: null, nationality_code: 'SA', citizen_status: 'SA', immigrant_status: '03', socioeconomic_code: null,
  home_address: null, postal_address: null, province_code: null, home_language: null, date_of_birth: '1995-01-01', needs_dob: false, stats_area_code: null, flc_code: null, flc_sor_number: null,
  popi_agreed_at: null, equity: null, disability_status: null, disability_rating: null, missing } });

/** 5c-2: a learner cannot miss the details QCTO needs: a window names each one and the form opens at the first. */
describe('5c-2 details gate', () => {
  it('names each missing detail, cannot be closed, and leads to the form with the missing fields outlined', async () => {
    mockApi({ '/learn/me/qcto': details(['title', 'home_language', 'home_address']), '/learn/home': { data: { enrolments: [], learner: null } } },
      session({ permissions: ['learning.use'], navigation: nav('learn', 'learn.courses', 'learn.simulate', 'learn.progress', 'learn.details') }));
    renderAt('/learn');
    const gate = await screen.findByRole('dialog', { name: 'Finish your details to start' });
    expect(within(gate).getByText('3 left')).toBeInTheDocument();
    expect(within(gate).getByText('Home language')).toBeInTheDocument();
    expect(within(gate).queryByRole('button', { name: /close/i })).not.toBeInTheDocument();
    fireEvent.click(within(gate).getByRole('button', { name: 'Complete my details' }));
    expect(await screen.findByLabelText('Home language')).toBeInTheDocument();
    expect(screen.queryByRole('dialog', { name: 'Finish your details to start' })).not.toBeInTheDocument();
    expect(screen.getAllByText('Needed').length).toBeGreaterThanOrEqual(2);
  });

  it('does not show when nothing is missing (the Stats SA code is the academy\'s job)', async () => {
    mockApi({ '/learn/me/qcto': details([]), '/learn/home': { data: { enrolments: [], learner: null } } }, session({ permissions: ['learning.use'], navigation: nav('learn') }));
    renderAt('/learn');
    await screen.findByRole('heading', { level: 1 });
    expect(screen.queryByRole('dialog', { name: 'Finish your details to start' })).not.toBeInTheDocument();
  });
});
