import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { mockApi, nav, renderAt, session } from './harness';

afterEach(() => vi.unstubAllGlobals());

const learner = () => session({ permissions: ['learning.use'], navigation: nav('learn', 'learn.details', 'learn.documents', 'learn.account') });
const wallet = [{ enrolment_id: 'e1', programme: 'Technical Support', class: 'TS February', status: 'active', documents: [
  { key: 'letter', state: 'ready', url: '/enrolments/e1/acceptance-letter', number: 'DOC-2027-000012', issued_at: '2027-02-01T09:00:00Z' },
  { key: 'induction', state: 'to_sign', url: null, sign: '/learn/enrolments/e1/induction' },
  { key: 'work_experience', state: 'ready', url: '/enrolments/e1/work-experience', days: 12, mentor_signed: false },
] }];

describe('SF-4e-2 my documents', () => {
  it('lists the learner\'s documents, downloads one and links to signing', async () => {
    const calls = mockApi({ '/learn/documents': { data: wallet }, '/enrolments/e1/acceptance-letter': new Blob(['%PDF'], { type: 'application/pdf' }) }, learner());
    renderAt('/learn/documents');
    const card = within(await screen.findByRole('region', { name: 'Technical Support · TS February' }));
    const letter = within(card.getByRole('listitem', { name: 'Letter of registration and acceptance' }));
    expect(letter.getByText(/DOC-2027-000012/)).toBeInTheDocument();
    expect(card.getByText('12 confirmed days · Not signed by your mentor yet')).toBeInTheDocument();
    expect(card.getByRole('link', { name: 'Read and sign' })).toHaveAttribute('href', '/learn/enrolments/e1/induction');
    fireEvent.click(letter.getByRole('button', { name: 'Download Letter of registration and acceptance' }));
    await waitFor(() => expect(calls.mock.calls.some(([u]) => String(u).endsWith('/enrolments/e1/acceptance-letter'))).toBe(true));
  });
});
