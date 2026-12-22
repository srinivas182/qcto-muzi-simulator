import { fireEvent, screen, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';

beforeEach(() => localStorage.clear());

const rows = [
  { id: 'q1', question: 'How does attendance work?', answer: 'Learners check in on their own device.', answered: true, asked_at: new Date().toISOString() },
  { id: 'q2', question: 'Do you do bursaries?', answer: 'I can’t find that on our website.', answered: false, asked_at: new Date().toISOString() },
];

describe('LP-2 website questions', () => {
  it('HQ sees what visitors asked Ask Julo, which ones the website could not answer, and when Julo is off', async () => {
    const fetch = mockApi({
      '/platform/website-questions': () => ({ data: rows, meta: { available: false, last_30_days: 2, unanswered_30_days: 1 } }),
    }, session({ area: 'platform', permissions: ['providers.view'], navigation: nav('hq.websitequestions'), tenant: null }));
    renderAt('/hq/websitequestions');
    expect(await screen.findByText('How does attendance work?')).toBeInTheDocument();
    expect(screen.getByText('2 questions in the last 30 days')).toBeInTheDocument();
    expect(screen.getByText('1 Julo could not answer')).toBeInTheDocument();
    expect(screen.getByText('Not on the website')).toBeInTheDocument();
    expect(screen.getByRole('status')).toHaveTextContent('Julo is off');
    fireEvent.click(screen.getByRole('radio', { name: 'Not answered' }));
    await waitFor(() => expect(fetch.mock.calls.some(([u]) => String(u).includes('show=unanswered'))).toBe(true));
  });
});
