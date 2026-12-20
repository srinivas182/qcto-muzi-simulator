import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';

const hq = () => session({ area: 'platform', tenant: null, permissions: ['programmes.view', 'programmes.manage', 'content.author'], navigation: nav('hq.programmes') });

/** U7-0: HQ confirms each programme's route to certification (suggested at import) and sees it on the Programmes list. */
describe('U7-0 route to certification', () => {
  it('shows the suggestion and confirms the legacy route with its SETA and last enrolment date', async () => {
    const route = { route: null, quality_body: null, quality_partner: null, last_enrolment: null, confirmed: false,
      suggested: { route: 'legacy', body: null, reason: 'It is a unit-standard qualification (SAQA 78964).' } };
    const calls = mockApi({ '/platform/programmes/technical-support': (init?: RequestInit) => (init?.method === 'PUT' ? { data: {} }
      : { data: { programme: { code: 'technical-support', prefix: 'TS', title: 'Technical Support', family: 'x', status: 'active', route }, versions: [], current: null } }),
    '/platform/programmes': { data: [] },
    '/platform/programmes/technical-support/route': { data: { ...route, route: 'legacy', quality_body: 'MICT SETA', last_enrolment: '2028-06-30', confirmed: true } } }, hq());
    renderAt('/hq/programmes/technical-support');
    const card = await screen.findByLabelText('Route to certification');
    expect(card).toHaveTextContent('Suggested: Legacy (unit standards). It is a unit-standard qualification (SAQA 78964).');
    expect(within(card).getByRole('radio', { name: /Legacy \(unit standards\) · suggested/ })).toBeChecked();
    fireEvent.change(within(card).getByLabelText('Certified by'), { target: { value: 'MICT SETA' } });
    fireEvent.change(within(card).getByLabelText('Last date a new class can start'), { target: { value: '2028-06-30' } });
    fireEvent.click(within(card).getByRole('button', { name: 'Confirm' }));
    await waitFor(() => expect(calls.mock.calls.some(([u]) => String(u).endsWith('/route'))).toBe(true));
    const body = JSON.parse(String((calls.mock.calls.find(([u]) => String(u).endsWith('/route'))![1] as RequestInit).body));
    expect(body).toEqual({ route: 'legacy', quality_body: 'MICT SETA', quality_partner: null, last_enrolment: '2028-06-30' });
  });

  it('shows each programme\'s route on the list and filters by it', async () => {
    const p = (code: string, title: string, route: string | null, body: string | null) => ({ code, prefix: code.slice(0, 3).toUpperCase(), title, family: 'x', summary: '', version: 1, published_at: null, counts: null, draft: null, status: 'active', route, quality_body: body });
    mockApi({ '/platform/programmes': { data: [p('technical-support', 'Technical Support', 'legacy', 'MICT SETA'), p('cyber-security-analyst', 'Cyber Security Analyst', 'qcto', 'QCTO'), p('systems-support', 'Systems Support', null, null)] },
      '/platform/readiness': { data: { month: { spent: 0, budget: null, left: null, calls: 0 }, programmes: [] } } }, hq());
    renderAt('/hq/programmes');
    expect(await screen.findByRole('row', { name: /Technical Support/ })).toHaveTextContent('Legacy (unit standards) · MICT SETA');
    expect(screen.getByRole('row', { name: /Cyber Security Analyst/ })).toHaveTextContent('QCTO (Occupational Certificate) · QCTO');
    expect(screen.getByRole('row', { name: /Systems Support/ })).toHaveTextContent('Route not set');
    fireEvent.change(screen.getByLabelText('Route'), { target: { value: 'none' } });
    expect(screen.queryByRole('row', { name: /Technical Support/ })).not.toBeInTheDocument();
    expect(screen.getByRole('row', { name: /Systems Support/ })).toBeInTheDocument();
  });
  it('SF-4a-6: says when the route was set automatically from the curriculum', async () => {
    const route = { route: 'legacy', quality_body: 'MICT SETA', quality_partner: null, last_enrolment: null, confirmed: false, automatic: true,
      suggested: { route: 'legacy', body: 'MICT SETA', reason: 'It is a unit-standard qualification (SAQA 78964).' } };
    mockApi({ '/platform/programmes/technical-support': { data: { programme: { code: 'technical-support', prefix: 'TS', title: 'Technical Support', family: 'x', status: 'active', route }, versions: [], current: null } },
      '/platform/programmes': { data: [] } }, hq());
    renderAt('/hq/programmes/technical-support');
    const card = await screen.findByLabelText('Route to certification');
    expect(card).toHaveTextContent('Legacy route, certified by MICT SETA');
    expect(card).toHaveTextContent('Set automatically from the curriculum. It is a unit-standard qualification (SAQA 78964).');
  });
});
