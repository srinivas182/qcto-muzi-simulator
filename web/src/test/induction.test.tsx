import { fireEvent, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';

afterEach(() => vi.unstubAllGlobals());

const learner = () => session({ permissions: ['learning.use'], navigation: nav('learn') });
const pending = { status: 'pending', programme: 'Technical Support', full_name: 'Thandiwe Mokoena', items: ['Welcome and tour', 'Code of conduct', 'Appeals'], learner_signed_at: null, staff_signed_at: null };

describe('SF-3c induction checklist', () => {
  it('the learner ticks every item and signs with their full name', async () => {
    const calls = mockApi({ '/learn/enrolments/e1/induction': (init?: RequestInit) => ({ data: init?.method === 'POST' ? { ...pending, status: 'learner_signed', learner_signed_at: '2027-02-01T09:00:00Z' } : pending }) }, learner());
    renderAt('/learn/enrolments/e1/induction');
    const sign = await screen.findByRole('button', { name: 'Sign induction checklist' });
    fireEvent.change(screen.getByLabelText('Type your full name to sign'), { target: { value: 'King' } }); // OB-5b: a different name cannot sign
    expect(screen.getByText('Type your full name exactly as on your profile: Thandiwe Mokoena')).toBeInTheDocument();
    expect(sign).toBeDisabled();
    fireEvent.change(screen.getByLabelText('Type your full name to sign'), { target: { value: 'Thandiwe Mokoena' } });
    fireEvent.click(screen.getByLabelText('Welcome and tour'));
    fireEvent.click(screen.getByLabelText('Code of conduct'));
    expect(sign).toBeDisabled(); // every item must be ticked
    fireEvent.click(screen.getByLabelText('Appeals'));
    fireEvent.click(sign);
    await waitFor(() => {
      const post = calls.mock.calls.find(([u, i]) => String(u).endsWith('/learn/enrolments/e1/induction') && (i as RequestInit | undefined)?.method === 'POST');
      expect(JSON.parse(String((post?.[1] as RequestInit).body))).toEqual({ ticks: [true, true, true], name: 'Thandiwe Mokoena', location: 'unavailable' }) // 5c-S: no GPS in the test browser: recorded as unavailable, never blocking;
    });
    expect(await screen.findByText('You signed. Waiting for your centre to countersign.')).toBeInTheDocument();
  });

  it('offers the signed checklist once the academy countersigned', async () => {
    mockApi({ '/learn/enrolments/e1/induction': { data: { ...pending, status: 'complete', learner_signed_at: '2027-02-01T09:00:00Z', staff_signed_at: '2027-02-02T09:00:00Z' } } }, learner());
    renderAt('/learn/enrolments/e1/induction');
    expect(await screen.findByRole('link', { name: 'Download signed checklist' })).toHaveAttribute('href', expect.stringContaining('/enrolments/e1/induction.pdf'));
  });
});
