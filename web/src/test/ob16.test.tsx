import { fireEvent, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { QctoDetails } from '@simuwork/core';
import { mockApi, nav, renderAt, session } from './harness';

afterEach(() => vi.unstubAllGlobals());

const learner = () => session({ permissions: ['learning.use'], navigation: nav('learn', 'learn.details', 'learn.documents') });

/** OB-16: Varad's learner observations, 25 Dec 2026 (part 1). */
describe('OB-16 learner round 1', () => {
  it('#1 the postal code message sits under Postal code, not under the street', async () => {
    const details: QctoDetails = { title: 'Mrs', middle_name: null, alt_id_type: null, nationality_code: 'SA', citizen_status: 'SA', immigrant_status: '03', socioeconomic_code: null,
      home_address: { line1: 'Emfuleni Access Road', line2: 'Lephalale Ward 3', line3: null, postal_code: '' }, postal_address: null, province_code: null, stats_area_code: null,
      flc_code: null, flc_sor_number: null, popi_agreed_at: '2027-01-01', equity: null, disability_status: null, disability_rating: null, missing: [] };
    const msg = 'The postal code has 4 digits.';
    mockApi({
      '/learn/me/qcto': (init?: RequestInit) => init?.method === 'PATCH'
        ? new Response(JSON.stringify({ message: msg, errors: { 'home_address.postal_code': [msg] } }), { status: 422, headers: { 'Content-Type': 'application/json' } })
        : { data: details },
      '/learn/home': { data: { learner: null, enrolments: [] } },
    }, learner());
    renderAt('/learn/details');
    const postal = (await screen.findAllByLabelText('Postal code', {}, { timeout: 4000 }))[0]!;
    fireEvent.blur(postal);
    expect(postal).toHaveAccessibleDescription(msg);
    fireEvent.click(screen.getByRole('button', { name: 'Save details' }));
    await waitFor(() => expect(postal).toHaveAccessibleDescription(msg));
    expect(screen.queryByRole('alert', { name: msg })).toBeNull();
    expect(screen.getAllByText(msg)).toHaveLength(1);
  });

  it('#4 a signed induction checklist says it waits for the academy to countersign', async () => {
    mockApi({ '/learn/documents': { data: [{ enrolment_id: 'e1', programme: 'JavaScript Programmer', class: 'Machine Learning', status: 'active', documents: [
      { key: 'induction', state: 'waiting', url: null, sign: null }] }] } }, learner());
    renderAt('/learn/documents');
    expect(await screen.findByText('You signed it. Waiting for the academy to countersign it.')).toBeInTheDocument();
  });
});
