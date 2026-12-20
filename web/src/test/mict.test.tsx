import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';

const hq = (permissions: string[]) => session({ area: 'platform', tenant: null, permissions, navigation: nav('hq', 'hq.programmes') });
const content = { programme: { code: 'technical-support', prefix: 'TS', title: 'Technical Support', family: 'IT' }, version: 1, status: 'published', summary: '', purpose: '', occupations: [], workplace_requirements: [], tools: [], to_confirm: [], source: null, change_notes: null, published_at: '2026-11-27T10:00:00Z', qualifications: [], duty_areas: [] };
const programme = { data: { programme: { code: 'technical-support', prefix: 'TS', title: 'Technical Support', family: 'IT', status: 'active' }, versions: [{ version: 1, status: 'published', change_notes: null, published_at: null, created_at: null }], current: content } };

describe('SF-4a-2 unit standards and MICT sheets', () => {
  it('HQ pastes the unit standards, checks them and saves', async () => {
    const parsed = { rows: [{ saqa_id: '114076', title: 'Interpret and use information from texts', nqf_level: 4, credits: 5, kind: 'fundamental' }], skipped: ['SAQA ID\tTitle'] };
    const calls = mockApi({ '/platform/programmes/technical-support': programme, '/platform/programmes/technical-support/unit-standards': { data: parsed.rows }, '/platform/unit-standards/parse': { data: parsed } },
      hq(['programmes.view', 'programmes.manage']));
    renderAt('/hq/programmes/technical-support');
    const card = within(await screen.findByRole('region', { name: 'Unit standards (legacy route)' }));
    fireEvent.change(card.getByLabelText(/Paste from Excel or the SAQA site/), { target: { value: 'SAQA ID\tTitle\n114076\tInterpret and use information from texts\t4\t5' } });
    fireEvent.click(card.getByRole('button', { name: 'Read the list' }));
    expect(await card.findByLabelText('SAQA ID, row 1')).toHaveValue('114076');
    expect(card.getByText('1 lines were not unit standards and were left out (headings, blanks).')).toBeInTheDocument();
    fireEvent.click(card.getByRole('button', { name: 'Save unit standards' }));
    await waitFor(() => {
      const put = calls.mock.calls.find(([u, i]) => String(u).endsWith('/platform/programmes/technical-support/unit-standards') && (i as RequestInit | undefined)?.method === 'PUT');
      expect(JSON.parse(String((put?.[1] as RequestInit).body))).toEqual({ rows: parsed.rows });
    });
  });
});
